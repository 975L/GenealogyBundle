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
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Service\DateChecks;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Contracts\Translation\TranslatorInterface;

// The checks of the tree on the site's MCP endpoint, for an account that edits the site: the people who may be one, answered one person or two, and the dates that cannot be
class TreeCheckMcpProvider implements McpToolProviderInterface
{
    public function __construct(
        private readonly Duplicates $duplicates,
        private readonly DateChecks $dateChecks,
        private readonly TranslatorInterface $translator,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'tree_check';
    }

    public function getMcpInstructions(): string
    {
        return 'The tree is a copy of the GEDCOM exported by the genealogy software, so nothing is corrected on the site: a check lists what to correct in the software, which the next import brings. Each import lists the people who may be one (same names whatever the case and accents, compatible sex, years at most two apart, never a parent and their child): a human answers "same", the pair then listed until the two are merged in the software, or "different", never asked again. The dates that cannot be (death before birth, parent too young, child born after a parent died, union before birth or after death...) are read from the tree each time.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_duplicate_list', 'People who may be one', 'The pairs of people who may be one person, those waiting for an answer first: id of the pair, answer (null, or "same" when they still have to be merged in the genealogy software), and both people with uid, id in the file, name and years.', $this->list(...));
        yield new McpTool('genealogy_duplicate_resolve', 'Answer a pair of people', 'Answers a pair given by its id: "same" for one person, to merge in the genealogy software (the site merges nothing), "different" for two people, never asked again. A pair is answered once.', $this->resolve(...), true);
        yield new McpTool('genealogy_date_issues', 'Dates to check', 'The dates that cannot be, by person: the issue in words, and the other person it is read against (the child, or the spouse), each with uid, id in the file and name.', $this->dateIssues(...));
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $this->guard();

        return array_map(static fn (array $duplicate): array => [
            'id' => $duplicate['id'],
            'answer' => $duplicate['answer'],
            'found' => $duplicate['foundAt']->format('Y-m-d'),
            'people' => [self::person($duplicate['person']), self::person($duplicate['other'])],
        ], $this->duplicates->open());
    }

    // Answers a pair as the buttons of the back office do
    /**
     * @param int    $id     the id of the pair, from genealogy_duplicate_list
     * @param string $answer "same" or "different"
     *
     * @return array{id: int, answer: ?string}
     */
    public function resolve(int $id, string $answer): array
    {
        $this->guard();
        try {
            $duplicate = $this->duplicates->resolve($id, $answer);
        } catch (\InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage() . ' List the pairs with genealogy_duplicate_list.');
        }

        return ['id' => (int) $duplicate->getId(), 'answer' => $duplicate->getAnswer()];
    }

    /** @return list<array<string, mixed>> */
    public function dateIssues(): array
    {
        $this->guard();

        return array_map(fn (array $issue): array => [
            'person' => self::person($issue['person']),
            'issue' => $issue['issue'],
            'text' => $this->translator->trans('chart.reliability_issue_' . $issue['issue'], $issue['parameters'], 'genealogy'),
            'other' => null !== $issue['other'] ? self::person($issue['other']) : null,
        ], $this->dateChecks->all());
    }

    // The role answering the checks on the site
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not work on the checks of the tree.');
    }

    /** @return array{uid: string, xref: string, name: string, birth: ?int, death: ?int} */
    private static function person(Person $person): array
    {
        return ['uid' => $person->getUid(), 'xref' => $person->getReference(), 'name' => $person->getFullName(), 'birth' => $person->getBirthYear(), 'death' => $person->getDeathYear()];
    }
}
