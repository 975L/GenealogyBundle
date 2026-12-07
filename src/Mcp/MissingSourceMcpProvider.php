<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Mcp\McpToolProviderInterface;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Contracts\Translation\TranslatorInterface;

// The missing sources on the site's MCP endpoint, for an account that marks them on the site: the records the nearest generation of a person still misses, and the records searched for in vain, marked, listed and asked for again
class MissingSourceMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MissingSources $missingSources,
        private readonly UnfoundRecordRepository $unfoundRecordRepository,
        private readonly TranslatorInterface $translator,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'missing_source';
    }

    public function getMcpInstructions(): string
    {
        return 'The missing sources are the civil records (birth, death, marriage of two ancestors) no citation proves yet among the ancestors of a person, read from the GEDCOM: the nearest generation still missing one is listed, the next coming once each of its records is found, which a new import with the scan brings, or marked as searched for in vain. A record is named by the id of its person, or of the family for a marriage, and its kind. The members see the list of their own ancestors on the site and tell what they know through a form sent by email.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('missing_source_list', 'Missing sources', 'The nearest generation of the ancestors of a person (id "I0001") still missing records, and each of them: kind (birth, death, marriage), id of the person or family, Sosa number, the people, the date and place known and where to look for it.', $this->list(...));
        yield new McpTool('missing_source_unfound_list', 'Records searched for in vain', 'The records marked as searched for in vain, the latest first: id of the person or family, kind, name, day and note.', $this->unfound(...));
        yield new McpTool('missing_source_unfound_mark', 'Mark a record searched for in vain', 'Marks a record as searched for in vain, with a note on where it was looked for, so that the missing sources no longer ask for it.', $this->mark(...), true);
        yield new McpTool('missing_source_unfound_remove', 'Ask for a record again', 'Removes the mark of a record searched for in vain, the missing sources asking for it again.', $this->remove(...), true);
    }

    /** @return array{generation: ?int, records: list<array<string, mixed>>} */
    public function list(string $xref): array
    {
        $this->guard();
        if (null === $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref])) {
            throw new ToolCallException(sprintf('Nobody has the id "%s": find it with genealogy_person_search.', $xref));
        }
        $missing = $this->missingSources->nextGeneration($xref);

        return [
            'generation' => $missing['generation'] ?? null,
            'records' => array_map(fn (array $record): array => [
                'kind' => $record['kind'],
                'xref' => $record['xref'],
                'number' => $record['number'],
                'people' => array_map(static fn (Person $person): array => ['xref' => $person->getXref(), 'name' => $person->getFullName()], $record['people']),
                'date' => $record['event']?->getDateRaw(),
                'place' => $record['event']?->getPlace()?->getName(),
                'where' => $this->translator->trans('missing_source.where_' . $record['where']['hint'], $record['where']['parameters'], 'genealogy'),
            ], $missing['records'] ?? []),
        ];
    }

    /** @return list<array<string, string|null>> */
    public function unfound(): array
    {
        $this->guard();

        return array_map(self::item(...), $this->unfoundRecordRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']));
    }

    // A record marked as the button of the missing sources marks it, its note written again when already marked
    /**
     * @param string  $xref id of the person, or of the family for a marriage, as "I0001"
     * @param string  $kind birth, death or marriage
     * @param ?string $note where it was looked for
     *
     * @return array<string, string|null>
     */
    public function mark(string $xref, string $kind, ?string $note = null): array
    {
        $this->guard();
        $label = $this->missingSources->label($xref, $kind) ?? throw new ToolCallException(sprintf('No %s record for the id "%s": a kind is birth, death or marriage, a marriage named by the id of its family.', $kind, $xref));
        $record = $this->unfoundRecordRepository->findOneByRecord($xref, $kind);
        $managed = null !== $record;
        $record ??= new UnfoundRecord($xref, $kind, $label);
        $this->save($record->setNote($note), $managed);

        return self::item($record);
    }

    /** @return array{removed: bool} */
    public function remove(string $xref, string $kind): array
    {
        $this->guard();
        $record = $this->unfoundRecordRepository->findOneByRecord($xref, $kind) ?? throw new ToolCallException(sprintf('The %s record of "%s" is not marked.', $kind, $xref));
        $this->entityManager->remove($record);
        $this->entityManager->flush();

        return ['removed' => true];
    }

    // The role marking records on the site
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not work on the missing sources.');
    }

    /** @return array<string, string|null> */
    private static function item(UnfoundRecord $record): array
    {
        return [
            'xref' => $record->getXref(),
            'kind' => $record->getKind(),
            'label' => $record->getLabel(),
            'date' => $record->getCreatedAt()->format('Y-m-d'),
            'note' => $record->getNote(),
        ];
    }
}
