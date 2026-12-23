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
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Service\TreeHistory;
use Doctrine\ORM\EntityManagerInterface;

// The history of a person read by an agent as members read it on their sheet, and that of the whole tree as its page shows it, only ever written by the imports
class HistoryMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TreeHistory $treeHistory,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'genealogy_history';
    }

    public function getMcpInstructions(): string
    {
        return 'Each import of the tree records what it added, changed and removed, which the sheet of a person shows as their history, and the history page of the site day by day for the whole tree.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_history', 'History of a person', 'What the imports added to a person and to the unions they founded, changed or removed, the latest day first: the day, whether it is that very day or some unknown time up to it (exact), and for each entry the uid of its record, the action (added, changed, removed), the kind (' . implode(', ', HistoryEntry::KINDS) . '), its detail (the GEDCOM tag of an event or of the event an event_note is on, the id of a media or a source) and the values before and after, as the genealogy software wrote them (an event as its value, date, place and address, a source as its title and page).', $this->historyOf(...));
        yield new McpTool('genealogy_history_days', 'History of the tree', 'What the imports did to the whole tree, the latest day first, 30 days unless told: the day, whether it is that very day or some unknown time up to it (exact), the people added (present: those still in the tree), those whose sheet or unions changed and those removed, each by id and name, and the count of photos and documents added.', $this->days(...));
    }

    // The history of the whole tree as plain values
    /**
     * @param int $days days given at most, the latest
     *
     * @return list<array{day: string, exact: bool, added: array<string, string>, present: list<string>, changed: array<string, string>, removed: array<string, string>, media: int}>
     */
    public function days(int $days = 30): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        return array_map(static fn (array $day): array => [...$day, 'day' => $day['day']->format('Y-m-d')], $this->treeHistory->days(max(1, $days)));
    }

    // The history of a person as plain values
    /** @return list<array{day: string, exact: bool, entries: list<array{record: string, action: string, kind: string, detail: ?string, before: ?list<string>, after: ?list<string>}>}> */
    public function historyOf(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $person = $this->person($xref);

        return array_map(static fn (array $day): array => [
            'day' => $day['day']->format('Y-m-d'),
            'exact' => $day['exact'],
            'entries' => array_map(static fn (HistoryEntry $entry): array => [
                'record' => $entry->getUid(),
                'action' => $entry->getAction()->value,
                'kind' => $entry->getKind(),
                'detail' => $entry->getDetail(),
                'before' => $entry->getOldValue(),
                'after' => $entry->getNewValue(),
            ], $day['entries']),
        ], $this->treeHistory->of($person));
    }
}
