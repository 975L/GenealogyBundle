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

// The people named like a person: those of their surname sharing a given name, and their ancestors of the same first given name, each with their kinship
final class Homonyms
{
    // The homonyms of a person of this tree: ancestors from the nearest, the others by the same first given name, then the most given names shared, then by birth
    /** @return array{names: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>, ancestors: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>} */
    public static function of(Person $person, FamilyTree $tree): array
    {
        $givenNames = self::givenNames($person);
        $ancestors = [] === $givenNames ? [] : self::ancestors($person, $givenNames[0]);
        $names = [] === $givenNames ? [] : self::names($person, $givenNames, $tree, $ancestors);

        return [
            'names' => self::ties($names, $person, $tree),
            'ancestors' => self::ties($ancestors, $person, $tree),
        ];
    }

    // The ancestors of this first given name, the nearest first, one reached by several lines told once
    /** @return list<Person> */
    private static function ancestors(Person $person, string $firstName): array
    {
        $found = [];
        foreach (AncestorTree::of($person)->people as $ancestor) {
            if ($ancestor !== $person && $firstName === (self::givenNames($ancestor)[0] ?? null)) {
                $found[spl_object_id($ancestor)] = $ancestor;
            }
        }

        return array_values($found);
    }

    // The people of the same surname sharing any given name, the ancestors already told left out
    /**
     * @param non-empty-list<string> $givenNames
     * @param list<Person>           $ancestors
     *
     * @return list<Person>
     */
    private static function names(Person $person, array $givenNames, FamilyTree $tree, array $ancestors): array
    {
        $surname = SearchText::terms($person->getSurname());
        if ([] === $surname) {
            return [];
        }

        $found = [];
        foreach ($tree->people() as $other) {
            if ($other === $person || $surname !== SearchText::terms($other->getSurname()) || \in_array($other, $ancestors, true)) {
                continue;
            }
            $theirs = self::givenNames($other);
            $shared = \count(array_intersect($givenNames, $theirs));
            if ($shared > 0) {
                $found[] = ['person' => $other, 'order' => [$givenNames[0] === $theirs[0] ? 0 : 1, -$shared, $other->getBirthYear() ?? \PHP_INT_MAX, $other->getXref()]];
            }
        }
        usort($found, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_column($found, 'person');
    }

    // These people, each with what they are to the person, whose ancestors are climbed once for all
    /**
     * @param list<Person> $people
     *
     * @return list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>
     */
    private static function ties(array $people, Person $person, FamilyTree $tree): array
    {
        $climbed = [] === $people ? [] : Kinship::ascend($person);

        return array_map(static function (Person $homonym) use ($person, $tree, $climbed): array {
            $kinship = Kinship::between($homonym, $person, $tree, $climbed);

            return ['person' => $homonym, 'relation' => $kinship['relation'], 'parameters' => $kinship['parameters'], 'removed' => $kinship['removed']];
        }, $people);
    }

    // The given names without accents nor case, a compound one ("Jean-Baptiste") read as a single name, an initial or a "?" as none
    /** @return list<string> */
    private static function givenNames(Person $person): array
    {
        $names = array_map(static fn (string $name): string => implode('-', SearchText::terms($name)), preg_split('/[\s,]+/u', $person->getGivenNames()) ?: []);

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => \strlen($name) > 1)));
    }
}
