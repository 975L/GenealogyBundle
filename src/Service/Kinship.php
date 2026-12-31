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
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// Blood kinship through closest common ancestors: generations, lines, tie name, civil degree, half; spouses or unrelated
class Kinship implements TreeStateInterface
{
    // Ties told of two people at most, a forged tree tying them by thousands of lines
    public const int MAX_TIES = 10;

    // The ties named, each with a translation key per sex of the person ("chart.kinship_<tie>_<m|f|u>"), beside "self" and "none" told by a sentence of their own
    public const array RELATIONS = [
        'spouse',
        'parent', 'grandparent', 'great_grandparent', 'ancestor',
        'child', 'grandchild', 'great_grandchild', 'descendant',
        'sibling', 'half_sibling',
        'uncle', 'grand_uncle', 'great_grand_uncle', 'sibling_of_ancestor',
        'nephew', 'grand_nephew', 'great_grand_nephew', 'descendant_of_sibling',
        'cousin_1', 'cousin_2', 'cousin',
    ];

    // The suffixes of the keys by the sex of the person named
    public const array SEXES = ['m', 'f', 'u'];

    private ?FamilyTree $tree = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The tie between the people of these ids, null when the tree holds either of them not
    /** @return array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}|null */
    public function of(string $xref, string $otherXref): ?array
    {
        $tree = $this->tree();
        $person = $tree->get($xref);
        $other = $tree->get($otherXref);

        return null === $person || null === $other ? null : self::between($person, $other, $tree);
    }

    // The homonyms of the person of this id with their kinship, read in the same tree, null when it does not hold them
    /** @return array{names: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>, ancestors: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>}|null */
    public function homonyms(string $xref): ?array
    {
        $person = $this->tree()->get($xref);

        return null === $person ? null : Homonyms::of($person, $this->tree());
    }

    // The tree, read once
    private function tree(): FamilyTree
    {
        return $this->tree ??= FamilyTree::load($this->entityManager);
    }

    // Forgets the tree read, between two requests of a long-running process
    public function reset(): void
    {
        $this->tree = null;
    }

    // The tie of a person to another: "person is the <relation> of other", the ancestors of the other given when already climbed for many people
    /**
     * @param array<int, array{person: Person, depth: int, via: ?int}>|null $climbed
     *
     * @return array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}
     */
    public static function between(Person $person, Person $other, FamilyTree $tree, ?array $climbed = null): array
    {
        $tie = ['person' => $person, 'other' => $other, 'relation' => 'none', 'parameters' => [], 'degree' => null, 'removed' => 0, 'half' => false, 'ancestors' => [], 'personLine' => [], 'otherLine' => []];
        if ($person === $other) {
            return ['relation' => 'self'] + $tie;
        }

        $ties = self::ties($person, $other, $climbed);
        if ([] === $ties) {
            $spouses = array_filter($tree->unions($person), static fn (array $union): bool => $union['spouse'] === $other);

            return ['relation' => [] === $spouses ? 'none' : 'spouse'] + $tie;
        }

        return self::blood($person, $other, $ties[0]);
    }

    // The blood tie of a person to another through the common ancestors of one of their ties, the closest naming it
    /**
     * @param array{up: int, down: int, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $common
     *
     * @return array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}
     */
    public static function blood(Person $person, Person $other, array $common): array
    {
        [$up, $down] = [$common['up'], $common['down']];
        $half = self::isHalf($common);
        [$relation, $parameters] = self::name($up, $down, $half);

        return [
            'person' => $person,
            'other' => $other,
            'relation' => $relation,
            'parameters' => $parameters,
            'degree' => $up + $down,
            'removed' => $up >= 2 && $down >= 2 ? abs($up - $down) : 0,
            'half' => $half,
            'ancestors' => $common['ancestors'],
            'personLine' => $common['personLine'],
            'otherLine' => $common['otherLine'],
        ];
    }

    // The ties by blood of two people, closest first and MAX_TIES at most: common ancestors by the shortest line of each, those whose lines meet at a closer one left out
    /**
     * @param array<int, array{person: Person, depth: int, via: ?int}>|null $climbed
     *
     * @return list<array{up: int, down: int, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}>
     */
    public static function ties(Person $person, Person $other, ?array $climbed = null): array
    {
        [$mine, $theirs] = [self::ascend($person), $climbed ?? self::ascend($other)];
        $common = array_keys(array_intersect_key($mine, $theirs));
        usort($common, static fn (int $a, int $b): int => $mine[$a]['depth'] + $theirs[$a]['depth'] <=> $mine[$b]['depth'] + $theirs[$b]['depth']);

        $ties = [];
        $told = [];
        foreach ($common as $id) {
            if (self::MAX_TIES === \count($ties)) {
                break;
            }
            if (isset($told[$id])) {
                continue;
            }
            [$myHead, $theirHead] = [$mine[$id]['via'], $theirs[$id]['via']];
            [$personLine, $otherLine] = [self::line($mine, $myHead), self::line($theirs, $theirHead)];
            if ([] !== array_uintersect($personLine, $otherLine, static fn (Person $a, Person $b): int => spl_object_id($a) <=> spl_object_id($b))) {
                continue;
            }
            $ancestors = null === $myHead || null === $theirHead ? [$mine[$id]['person']] : self::shared($mine[$myHead]['person'], $theirs[$theirHead]['person']);
            foreach ($ancestors as $ancestor) {
                $told[spl_object_id($ancestor)] = true;
            }
            $ties[] = ['up' => $mine[$id]['depth'], 'down' => $theirs[$id]['depth'], 'ancestors' => $ancestors, 'personLine' => $personLine, 'otherLine' => $otherLine];
        }

        return $ties;
    }

    // All ancestors by object id, self included, with fewest generations and via which child, keeping first meeting so cycles end
    /** @return array<int, array{person: Person, depth: int, via: ?int}> */
    public static function ascend(Person $person): array
    {
        $reached = [spl_object_id($person) => ['person' => $person, 'depth' => 0, 'via' => null]];
        $queue = [$person];
        while (null !== $current = array_shift($queue)) {
            $id = spl_object_id($current);
            foreach ([$current->getFather(), $current->getMother()] as $parent) {
                if (null !== $parent && !isset($reached[spl_object_id($parent)])) {
                    $reached[spl_object_id($parent)] = ['person' => $parent, 'depth' => $reached[$id]['depth'] + 1, 'via' => $id];
                    $queue[] = $parent;
                }
            }
        }

        return $reached;
    }

    // The parents two children share, the father first, whichever way each was reached from the people compared
    /** @return list<Person> */
    private static function shared(Person $child, Person $other): array
    {
        return array_values(array_filter([$child->getFather(), $child->getMother()], static fn (?Person $parent): bool => null !== $parent && \in_array($parent, [$other->getFather(), $other->getMother()], true)));
    }

    // The line from a person up to the child of the common ancestors, the person first
    /**
     * @param array<int, array{person: Person, depth: int, via: ?int}> $reached
     *
     * @return list<Person>
     */
    private static function line(array $reached, ?int $id): array
    {
        $line = [];
        for (; null !== $id; $id = $reached[$id]['via']) {
            $line[] = $reached[$id]['person'];
        }

        return array_reverse($line);
    }

    // The name of a tie from the generations the person climbs (up) and the other climbs (down) to their common ancestors, with the figures it reads
    /** @return array{0: string, 1: array<string, int>} */
    public static function name(int $up, int $down, bool $half): array
    {
        return match (true) {
            0 === $up => self::step($down, ['parent', 'grandparent', 'great_grandparent'], 'ancestor', $down),
            0 === $down => self::step($up, ['child', 'grandchild', 'great_grandchild'], 'descendant', $up),
            1 === $up && 1 === $down => [$half ? 'half_sibling' : 'sibling', []],
            1 === $up => self::step($down - 1, ['uncle', 'grand_uncle', 'great_grand_uncle'], 'sibling_of_ancestor', $down - 1),
            1 === $down => self::step($up - 1, ['nephew', 'grand_nephew', 'great_grand_nephew'], 'descendant_of_sibling', $up - 1),
            default => self::cousin(min($up, $down) - 1),
        };
    }

    // A tie named for its first generations, by a generic name beyond
    /**
     * @param list<string> $names
     *
     * @return array{0: string, 1: array<string, int>}
     */
    private static function step(int $generations, array $names, string $beyond, int $count): array
    {
        return isset($names[$generations - 1]) ? [$names[$generations - 1], []] : [$beyond, ['%generations%' => $count]];
    }

    // Cousins named by the generations to their common ancestors: first and second cousins by name, beyond by degree
    /** @return array{0: string, 1: array<string, int>} */
    private static function cousin(int $degree): array
    {
        return $degree <= 2 ? ['cousin_' . $degree, []] : ['cousin', ['%degree%' => $degree]];
    }

    // A tie through one common ancestor only, reached by two of their unions: the child of each union heading each line has both parents known, one of them not shared
    /** @param array{up: int, down: int, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $common */
    private static function isHalf(array $common): bool
    {
        if (0 === $common['up'] || 0 === $common['down'] || 1 !== \count($common['ancestors'])) {
            return false;
        }
        $mine = $common['personLine'][array_key_last($common['personLine'])];
        $theirs = $common['otherLine'][array_key_last($common['otherLine'])];

        return self::hasBothParents($mine) && self::hasBothParents($theirs);
    }

    private static function hasBothParents(Person $person): bool
    {
        return null !== $person->getFather() && null !== $person->getMother();
    }
}
