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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\GenealogyBundle\Twig\LineageExtension;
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
        yield new McpTool('missing_source_list', 'Missing sources', 'A generation of the ancestors of a person (uid, or id "I0001") still missing records, the nearest unless one is given, and each of them: kind (birth, death, marriage), uid of the person or family, Sosa number, the people, how they are tied to the person, the date and place known; with how many records every generation misses.', $this->list(...));
        yield new McpTool('missing_source_unfound_list', 'Records searched for in vain', 'The records marked as searched for in vain, the latest first: uid of the person or family, kind, name, day and note.', $this->unfound(...));
        yield new McpTool('missing_source_unfound_mark', 'Mark a record searched for in vain', 'Marks a record as searched for in vain, with a note on where it was looked for, so that the missing sources no longer ask for it.', $this->mark(...), true);
        yield new McpTool('missing_source_unfound_remove', 'Ask for a record again', 'Removes the mark of a record searched for in vain, the missing sources asking for it again.', $this->remove(...), true);
    }

    // A generation's records, the nearest unless one is given, with the count of every generation
    /**
     * @param ?int $generation the generation, 2 for the parents, the nearest still missing records when not given
     *
     * @return array{generation: ?int, generations: array<int, int>, records: list<array<string, mixed>>}
     */
    public function list(string $xref, ?int $generation = null): array
    {
        $this->guard();
        $uid = $this->entityManager->getRepository(Person::class)->findOneBy([Person::isUid($xref) ? 'uid' : 'xref' => $xref])?->getUid() ?? throw new ToolCallException(sprintf('Nobody has the id "%s": find it with genealogy_person_search.', $xref));
        $generations = array_column($this->missingSources->generations($uid), null, 'generation');
        $missing = null !== $generation ? $generations[$generation] ?? null : (array_values($generations)[0] ?? null);

        return [
            'generation' => $missing['generation'] ?? null,
            'generations' => array_map(static fn (array $each): int => \count($each['records']), $generations),
            'records' => array_map(fn (array $record): array => [
                'kind' => $record['kind'],
                'uid' => $record['uid'],
                'number' => $record['number'],
                'people' => array_map(fn (Person $person): array => ['uid' => $person->getUid(), 'xref' => $person->getXref(), 'name' => $person->getFullName(), 'tie' => null !== $record['tie'] ? $this->translator->trans(LineageExtension::key($record['tie']['relation'], $person), $record['tie']['parameters'], 'genealogy') : null], $record['people']),
                'date' => $record['event']?->getDateRaw(),
                'place' => $record['event']?->getPlace()?->getName(),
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
     * @param string  $xref uid of the person, or of the family for a marriage, or its id in the genealogy software, as "I0001"
     * @param string  $kind birth, death or marriage
     * @param ?string $note where it was looked for
     *
     * @return array<string, string|null>
     */
    public function mark(string $xref, string $kind, ?string $note = null): array
    {
        $this->guard();
        $xref = $this->uid($xref, $kind);
        $label = $this->missingSources->label($xref, $kind) ?? throw new ToolCallException(sprintf('No %s record for the id "%s": a kind is birth, death or marriage, a marriage named by the id of its family.', $kind, $xref));
        $record = $this->unfoundRecordRepository->findOneByRecord($xref, $kind);
        $managed = null !== $record;
        $record ??= new UnfoundRecord($xref, $kind, $label);
        $this->save($record->setNote($note), $managed);
        $this->missingSources->reset();

        return self::item($record);
    }

    /** @return array{removed: bool} */
    public function remove(string $xref, string $kind): array
    {
        $this->guard();
        $record = $this->unfoundRecordRepository->findOneByRecord($this->uid($xref, $kind), $kind) ?? throw new ToolCallException(sprintf('The %s record of "%s" is not marked.', $kind, $xref));
        $this->entityManager->remove($record);
        $this->entityManager->flush();
        $this->missingSources->reset();

        return ['removed' => true];
    }

    // The role marking records on the site
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not work on the missing sources.');
    }

    // The uid of a record given by uid or by its id in the file, the family's for a marriage, the id itself when nobody has it
    private function uid(string $id, string $kind): string
    {
        if (Person::isUid($id)) {
            return $id;
        }

        return $this->entityManager->getRepository('marriage' === $kind ? Family::class : Person::class)->findOneBy(['xref' => $id])?->getUid() ?? $id;
    }

    /** @return array<string, string|null> */
    private static function item(UnfoundRecord $record): array
    {
        return [
            'uid' => $record->getUid(),
            'kind' => $record->getKind(),
            'label' => $record->getLabel(),
            'date' => $record->getCreatedAt()->format('Y-m-d'),
            'note' => $record->getNote(),
        ];
    }
}
