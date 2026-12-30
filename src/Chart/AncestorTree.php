<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Person;

// The known ancestors of a person numbered the Sosa way: 1 the person, 2n the father and 2n + 1 the mother of n; an ancestor reached twice (implex) holds both numbers
final readonly class AncestorTree
{
    // Far beyond any documented tree, a bound keeping the numbers within a 32-bit integer
    public const int MAX_GENERATIONS = 30;

    // A bound on the numbers given, a forged file marrying siblings at each generation doubling them endlessly
    public const int MAX_NUMBERS = 50000;

    /** @param array<int, Person> $people */
    private function __construct(
        public array $people,
    ) {
    }

    // The ancestors of a person, generation after generation; one already on the line down to the person is left out, a tree where someone is their own ancestor climbing forever otherwise
    public static function of(Person $root): self
    {
        $people = [1 => $root];
        $queue = [1];
        for ($index = 0; isset($queue[$index]) && \count($people) < self::MAX_NUMBERS; ++$index) {
            $number = $queue[$index];
            if (2 * $number >= 1 << self::MAX_GENERATIONS) {
                continue;
            }
            foreach ([2 * $number => $people[$number]->getFather(), 2 * $number + 1 => $people[$number]->getMother()] as $parentNumber => $parent) {
                if (null !== $parent && !self::onLine($people, $number, $parent)) {
                    $people[$parentNumber] = $parent;
                    $queue[] = $parentNumber;
                }
            }
        }
        ksort($people);

        return new self($people);
    }

    // The generation of a Sosa number, 1 for the person, 2 for the parents
    public static function generation(int $number): int
    {
        return \strlen(decbin($number));
    }

    // The person whose ancestors these are
    public function getRoot(): Person
    {
        return $this->people[1];
    }

    // Whether an ancestor holds this Sosa number
    public function has(int $number): bool
    {
        return isset($this->people[$number]);
    }

    // The number of generations known, the person counted
    public function getGenerations(): int
    {
        return self::generation((int) array_key_last($this->people));
    }

    // The people from a Sosa number down to the root, the ancestor first: what links them to the person a chart is drawn around
    /** @return list<Person> */
    public function line(int $number): array
    {
        return self::lineIn($this->people, $number);
    }

    // The people of a numbering from a Sosa number down to the root, a number missing on the way leaving its place out
    /**
     * @param array<int, Person> $people
     *
     * @return list<Person>
     */
    public static function lineIn(array $people, int $number): array
    {
        $line = [];
        for (; $number >= 1; $number >>= 1) {
            if (isset($people[$number])) {
                $line[] = $people[$number];
            }
        }

        return $line;
    }

    // Whether a person already stands on the line from a Sosa number down to the root, an implex through another child being no such case
    /** @param array<int, Person> $people */
    private static function onLine(array $people, int $number, Person $person): bool
    {
        for (; $number >= 1; $number >>= 1) {
            if ($people[$number] === $person) {
                return true;
            }
        }

        return false;
    }
}
