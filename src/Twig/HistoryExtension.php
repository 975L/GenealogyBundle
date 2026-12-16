<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\TreeHistory;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// The history of the tree for the pages: that of a person on their sheet, its values in words, the pages of its documents, and the day people joined the tree for the cursor of the wheel and of the tree
class HistoryExtension
{
    public function __construct(
        private readonly TreeHistory $treeHistory,
        private readonly GenealogyExtension $genealogyExtension,
        private readonly EventActs $eventActs,
    ) {
    }

    // The history of a person, day after day
    /** @return list<array{day: \DateTimeImmutable, exact: bool, entries: list<HistoryEntry>}> */
    #[AsTwigFunction('genealogy_history')]
    public function history(Person $person): array
    {
        return $this->treeHistory->of($person);
    }

    // The pages of the documents these days of a history tell of, by their id
    /**
     * @param list<array{entries: list<HistoryEntry>}> $days
     *
     * @return array<string, string>
     */
    #[AsTwigFunction('genealogy_history_documents')]
    public function documents(array $days): array
    {
        return array_map($this->eventActs->address(...), $this->treeHistory->documents($days));
    }

    // The day the last of these people joined the tree, null when unknown
    /** @param iterable<Person|null> $people */
    #[AsTwigFunction('genealogy_arrival')]
    public function arrival(iterable $people): ?string
    {
        return $this->treeHistory->arrival($people);
    }

    // The value of an entry before or after its change, the date of an event in the reader's language
    /** @param list<string>|null $value */
    #[AsTwigFilter('genealogy_history_value')]
    public function value(?array $value, HistoryEntry $entry): string
    {
        $value ??= [];
        if (HistoryEntry::EVENT === $entry->getKind() && '' !== ($value[1] ?? '')) {
            $value[1] = $this->genealogyExtension->date(new Event((string) $entry->getDetail())->setDate(GedcomDate::parse($value[1])));
        }

        return implode(' · ', array_filter($value, static fn (string $part): bool => '' !== $part));
    }
}
