<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// How well the ancestors of a person are proven, read from the GEDCOM alone: proven by a citation carrying a scan or the highest certainty (QUAY 3), sourced by any other citation, unsourced otherwise; with the dates that cannot be right
class AncestorReliability
{
    public const string PROVEN = 'proven';

    public const string SOURCED = 'sourced';

    public const string UNSOURCED = 'unsourced';

    // The levels and the dates to check, each named by a translation key of its own
    public const array LEVELS = [self::PROVEN, self::SOURCED, self::UNSOURCED];

    public const array ISSUES = ['death_before_birth', 'too_old', 'parent_too_young', 'mother_too_old', 'born_after_death'];

    // The bounds of DateChecks, kept here for the callers reading them from this class
    public const int YOUNGEST_PARENT = DateChecks::YOUNGEST_PARENT;

    public const int LONGEST_LIFE = DateChecks::LONGEST_LIFE;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The ancestors of the person generation after generation, each with its level, how many of each generation are known and proven, and the dates to check; null when nobody has this id
    /** @return array{person: Person, generations: list<array{generation: int, possible: int, known: int, proven: int, ancestors: list<array{number: int, person: Person, level: string}>}>, issues: list<array{number: int, person: Person, issue: string, parameters: array<string, int>}>}|null */
    public function of(string $xref): ?array
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $person = $tree->get($xref);
        if (null === $person) {
            return null;
        }

        $ancestors = AncestorTree::of($person)->people;
        $generations = [];
        $issues = [];
        foreach ($ancestors as $number => $ancestor) {
            $generation = AncestorTree::generation($number);
            $level = $this->level($ancestor, $tree);
            $generations[$generation] ??= ['generation' => $generation, 'possible' => 1 << ($generation - 1), 'known' => 0, 'proven' => 0, 'ancestors' => []];
            ++$generations[$generation]['known'];
            $generations[$generation]['proven'] += self::PROVEN === $level ? 1 : 0;
            $generations[$generation]['ancestors'][] = ['number' => $number, 'person' => $ancestor, 'level' => $level];
            foreach ($this->issues($number, $ancestor, $ancestors[intdiv($number, 2)] ?? null) as $issue => $parameters) {
                $issues[] = ['number' => $number, 'person' => $ancestor, 'issue' => $issue, 'parameters' => $parameters];
            }
        }

        return ['person' => $person, 'generations' => array_values($generations), 'issues' => $issues];
    }

    // The level of a person from the citations of their sheet, of their events and of their unions and the events of these
    private function level(Person $person, FamilyTree $tree): string
    {
        $records = [$person, ...$person->getEvents()];
        foreach ($tree->unions($person) as $union) {
            $records = [...$records, $union['family'], ...$union['family']->getEvents()];
        }

        $level = self::UNSOURCED;
        foreach ($records as $record) {
            foreach ($record->getCitations() as $citation) {
                if (self::proves($citation)) {
                    return self::PROVEN;
                }
                $level = self::SOURCED;
            }
        }

        return $level;
    }

    // Whether a citation proves what it is written on: a scan attached to it, or the highest certainty (QUAY 3)
    /** @param array<string, mixed> $citation */
    public static function proves(array $citation): bool
    {
        return true === ($citation['scan'] ?? false) || 3 === ($citation['quality'] ?? null);
    }

    // The dates of an ancestor that cannot be right, alone or beside the child the line goes through (DateChecks), each with the age or year it gives
    /** @return array<string, array<string, int>> */
    private function issues(int $number, Person $person, ?Person $child): array
    {
        $childBirth = 1 !== $number ? $child?->getBirthYear() : null;
        $issues = DateChecks::ofPerson($person);

        return null !== $childBirth ? [...$issues, ...DateChecks::ofParent($person, 1 === $number % 2, $childBirth)] : $issues;
    }
}
