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

// How far the ancestors of a person fold onto themselves (implexes): generation after generation, the places a full tree would hold, the Sosa numbers known and the different people filling them, and the ancestors holding several numbers
class AncestorImplexes
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The implexes of the ancestors of a person, null when nobody has this id
    /** @return array{person: Person, generations: list<array{generation: int, possible: int, known: int, distinct: int, completeness: float, implex: float, from: ?int, to: ?int}>, known: int, distinct: int, implex: float, repeats: list<array{person: Person, generation: int, numbers: list<int>}>}|null */
    public function of(string $xref): ?array
    {
        $person = FamilyTree::load($this->entityManager, true)->get($xref);

        return null === $person ? null : ['person' => $person, ...self::count(AncestorTree::of($person)->people)];
    }

    // The figures of ancestors numbered the Sosa way, an ancestor reached twice holding both numbers: by generation, the person being the first, then for the whole tree, and the ancestors holding several numbers by their first one
    /**
     * @param array<int, Person> $ancestors
     *
     * @return array{generations: list<array{generation: int, possible: int, known: int, distinct: int, completeness: float, implex: float, from: ?int, to: ?int}>, known: int, distinct: int, implex: float, repeats: list<array{person: Person, generation: int, numbers: list<int>}>}
     */
    public static function count(array $ancestors): array
    {
        $people = [];
        $known = [];
        $numbers = [];
        foreach ($ancestors as $number => $ancestor) {
            $generation = AncestorTree::generation($number);
            $people[$generation][spl_object_id($ancestor)] = $ancestor;
            $known[$generation] = ($known[$generation] ?? 0) + 1;
            $numbers[spl_object_id($ancestor)][] = $number;
        }

        $generations = [];
        foreach ($people as $generation => $distinct) {
            $generations[] = self::generation($generation, $known[$generation], $distinct);
        }

        $repeats = [];
        foreach ($numbers as $held) {
            if (\count($held) > 1) {
                $repeats[] = ['person' => $ancestors[$held[0]], 'generation' => AncestorTree::generation($held[0]), 'numbers' => $held];
            }
        }
        usort($repeats, static fn (array $a, array $b): int => $a['numbers'][0] <=> $b['numbers'][0]);

        return ['generations' => $generations, 'known' => \count($ancestors), 'distinct' => \count($numbers), 'implex' => self::rate(\count($ancestors), \count($numbers)), 'repeats' => $repeats];
    }

    // The figures of one generation: the places a full tree holds, those known and the different people filling them, the first and last years of birth known
    /**
     * @param array<int, Person> $distinct
     *
     * @return array{generation: int, possible: int, known: int, distinct: int, completeness: float, implex: float, from: ?int, to: ?int}
     */
    private static function generation(int $generation, int $known, array $distinct): array
    {
        $possible = 1 << ($generation - 1);
        $years = array_values(array_filter(array_map(static fn (Person $person): ?int => $person->getBirthYear(), $distinct), static fn (?int $year): bool => null !== $year));

        return [
            'generation' => $generation,
            'possible' => $possible,
            'known' => $known,
            'distinct' => \count($distinct),
            'completeness' => round(100 * $known / $possible, 1),
            'implex' => self::rate($known, \count($distinct)),
            'from' => [] === $years ? null : min($years),
            'to' => [] === $years ? null : max($years),
        ];
    }

    // The share of the known numbers held by an ancestor already counted, in percent
    private static function rate(int $known, int $distinct): float
    {
        return 0 === $known ? 0.0 : round(100 * ($known - $distinct) / $known, 1);
    }
}
