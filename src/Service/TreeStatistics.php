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
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The figures of the whole tree, worked out in PHP from the tree in memory once per import: its size, how long its people lived, how old they married and how many children their unions had century after century, the first names and surnames most borne and the longest lives; a figure only counts the people whose dates make it plausible
class TreeStatistics
{
    // The names and lives listed at most
    public const int TOP = 10;

    // The longest lives listed
    public const int LONGEST = 5;

    // The events dating a birth and a death, in the order the import reads a life span
    public const array BIRTHS = ['BIRT', 'CHR', 'BAPM'];
    public const array DEATHS = ['DEAT', 'BURI', 'CREM'];

    // The qualifiers of a date bounding it on one side only, an age read from them telling nothing ("before 1961")
    private const array BOUNDS = ['before', 'after'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    // The figures of the tree, kept until the next import (see TreeCacheInvalidator) under a key of its database, a site holding several trees, the people of the longest lives by their id and name
    /** @return array{people: int, unions: int, surnames: int, firstYear: ?int, lastYear: ?int, longevity: list<array{century: int, average: float, count: int}>, marriage: list<array{century: int, men: ?float, women: ?float, count: int}>, children: list<array{century: int, average: float, count: int}>, firstNames: array{men: list<array{name: string, count: int}>, women: list<array{name: string, count: int}>}, surnameRanks: list<array{name: string, count: int}>, longestLives: list<array{xref: string, name: string, age: int}>} */
    public function compute(): array
    {
        $database = $this->entityManager->getConnection()->getParams();

        return $this->cache->get('c975l_genealogy_statistics_' . md5(($database['host'] ?? '') . '/' . ($database['dbname'] ?? $database['path'] ?? '')), function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return $this->figures();
        });
    }

    // The people of the longest lives read back from their ids, for a page naming them with their dates
    /**
     * @param list<array{xref: string, name: string, age: int}> $lives
     *
     * @return list<array{person: Person, age: int}>
     */
    public function people(array $lives): array
    {
        $people = [];
        foreach ($this->entityManager->getRepository(Person::class)->findBy(['xref' => array_column($lives, 'xref')]) as $person) {
            $people[$person->getXref()] = $person;
        }

        return array_values(array_filter(array_map(static fn (array $life): ?array => isset($people[$life['xref']]) ? ['person' => $people[$life['xref']], 'age' => $life['age']] : null, $lives)));
    }

    // The figures read from the whole tree
    /** @return array<string, mixed> */
    private function figures(): array
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $people = $tree->people();
        $births = array_filter(array_map(static fn (Person $person): ?int => $person->getBirthYear(), $people));
        $surnames = array_unique(array_filter(array_map(static fn (Person $person): string => $person->getSurname(), $people)));

        return [
            'people' => \count($people),
            'unions' => \count($tree->families()),
            'surnames' => \count($surnames),
            'firstYear' => [] === $births ? null : min($births),
            'lastYear' => [] === $births ? null : max($births),
            'longevity' => self::longevity($people),
            'marriage' => self::marriage($tree->families()),
            'children' => self::children($tree->families()),
            'firstNames' => [
                'men' => self::ranks(array_map(static fn (Person $person): string => $person->getFirstName(), array_filter($people, static fn (Person $person): bool => Sex::Male === $person->getSex()))),
                'women' => self::ranks(array_map(static fn (Person $person): string => $person->getFirstName(), array_filter($people, static fn (Person $person): bool => Sex::Female === $person->getSex()))),
            ],
            'surnameRanks' => self::ranks(array_map(static fn (Person $person): string => $person->getSurname(), $people)),
            'longestLives' => self::longestLives($people),
        ];
    }

    // The first event of these kinds giving a year, as the import dates a birth or a death
    /** @param list<string> $kinds */
    public static function dated(Person $person, array $kinds): ?Event
    {
        foreach ($kinds as $kind) {
            foreach ($person->getEvents() as $event) {
                if ($kind === $event->getKind() && null !== $event->getYear()) {
                    return $event;
                }
            }
        }

        return null;
    }

    // The birth and death of a person when both are dated, neither bounded on one side only, and make a plausible life
    /** @return array{birth: Event, death: Event}|null */
    public static function life(Person $person): ?array
    {
        $birth = self::dated($person, self::BIRTHS);
        $death = self::dated($person, self::DEATHS);
        if (null === $birth || null === $death || \in_array($birth->getQualifier(), self::BOUNDS, true) || \in_array($death->getQualifier(), self::BOUNDS, true)) {
            return null;
        }
        $age = (int) $death->getYear() - (int) $birth->getYear();

        return $age < 0 || $age > AncestorReliability::LONGEST_LIFE ? null : ['birth' => $birth, 'death' => $death];
    }

    // The age at death in years of a plausible life
    private static function age(Person $person): ?int
    {
        $life = self::life($person);

        return null === $life ? null : (int) $life['death']->getYear() - (int) $life['birth']->getYear();
    }

    // The average age at death by century of birth
    /**
     * @param list<Person> $people
     *
     * @return list<array{century: int, average: float, count: int}>
     */
    private static function longevity(array $people): array
    {
        $ages = [];
        foreach ($people as $person) {
            $age = self::age($person);
            if (null !== $age) {
                $ages[self::century((int) $person->getBirthYear())][] = $age;
            }
        }

        return self::averages($ages);
    }

    // The average age of husbands and wives at their marriage by century of the marriage, an age under the youngest plausible parent left out
    /**
     * @param list<Family> $families
     *
     * @return list<array{century: int, men: ?float, women: ?float, count: int}>
     */
    private static function marriage(array $families): array
    {
        $ages = [];
        foreach ($families as $family) {
            $year = $family->getEvent('MARR')?->getYear();
            if (null === $year) {
                continue;
            }
            foreach (['men' => $family->getHusband(), 'women' => $family->getWife()] as $side => $spouse) {
                $birth = $spouse?->getBirthYear();
                if (null !== $birth && $year - $birth >= AncestorReliability::YOUNGEST_PARENT && $year - $birth <= AncestorReliability::LONGEST_LIFE) {
                    $ages[self::century($year)][$side][] = $year - $birth;
                }
            }
        }
        ksort($ages);

        return array_map(static fn (int $century, array $sides): array => [
            'century' => $century,
            'men' => isset($sides['men']) ? (float) (array_sum($sides['men']) / \count($sides['men'])) : null,
            'women' => isset($sides['women']) ? (float) (array_sum($sides['women']) / \count($sides['women'])) : null,
            'count' => \count($sides['men'] ?? []) + \count($sides['women'] ?? []),
        ], array_keys($ages), $ages);
    }

    // The average number of children by century, of the marriage or else of the first child born, of the unions whose siblings were searched for: a union holding one child only is most often a link of a line, whose brothers and sisters were never looked for
    /**
     * @param list<Family> $families
     *
     * @return list<array{century: int, average: float, count: int}>
     */
    private static function children(array $families): array
    {
        $counts = [];
        foreach ($families as $family) {
            $children = $family->getChildren()->toArray();
            $births = array_filter(array_map(static fn (Person $child): ?int => $child->getBirthYear(), $children));
            $year = $family->getEvent('MARR')?->getYear() ?? ([] === $births ? null : min($births));
            if (null !== $year && \count($children) > 1) {
                $counts[self::century($year)][] = \count($children);
            }
        }

        return self::averages($counts);
    }

    // The values of each century averaged, the centuries in order
    /**
     * @param array<int, list<int>> $values
     *
     * @return list<array{century: int, average: float, count: int}>
     */
    private static function averages(array $values): array
    {
        ksort($values);

        return array_map(static fn (int $century, array $items): array => ['century' => $century, 'average' => (float) (array_sum($items) / \count($items)), 'count' => \count($items)], array_keys($values), $values);
    }

    // The names most borne, the most borne first
    /**
     * @param array<string> $names
     *
     * @return list<array{name: string, count: int}>
     */
    public static function ranks(array $names): array
    {
        $counts = array_count_values(array_filter($names, static fn (string $name): bool => '' !== $name));
        arsort($counts);
        $top = \array_slice($counts, 0, self::TOP, true);

        return array_map(static fn (string | int $name, int $count): array => ['name' => (string) $name, 'count' => $count], array_keys($top), $top);
    }

    // The longest lives, the longest first, each person by their id and name
    /**
     * @param list<Person> $people
     *
     * @return list<array{xref: string, name: string, age: int}>
     */
    private static function longestLives(array $people): array
    {
        $lives = [];
        foreach ($people as $person) {
            $age = self::age($person);
            if (null !== $age) {
                $lives[] = ['xref' => $person->getXref(), 'name' => $person->getFullName(), 'age' => $age];
            }
        }
        usort($lives, static fn (array $a, array $b): int => $b['age'] <=> $a['age']);

        return \array_slice($lives, 0, self::LONGEST);
    }

    // The first year of the century of a year, 1800 for 1850
    public static function century(int $year): int
    {
        return intdiv($year, 100) * 100;
    }
}
