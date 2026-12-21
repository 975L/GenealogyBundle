<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;

// The tree around a person laid out as an hourglass, in pixels for an SVG: three generations of ancestors above, the person and their spouses in the middle, children and grandchildren below, each box in the colours shared by every chart and holding the given names, the surname and the dates on three lines, as wide as the longest of them, an arrow when the tree goes on beyond it, the lines joining parents to children, and where the union of each couple shown is told
class HourglassLayout
{
    // The narrowest and widest a box gets, its width being that of the longest given names, surname or dates of the drawing, and its height for the three lines
    private const int MIN_WIDTH = 100;

    private const int MAX_WIDTH = 200;

    public const int BOX_HEIGHT = 58;

    // Width of a character of the given names and of the surname written in capitals, at the size the names are written in, and the room left on each side
    private const float GIVEN_CHARACTER = 6.4;

    private const float SURNAME_CHARACTER = 8.4;

    // Width of a character of the dates under the names, and the room their two ticks take
    private const float DATES_CHARACTER = 6.2;

    private const int TICKS = 24;

    private const int PADDING = 10;

    // Room between two boxes of a row, and between two rows for the lines to turn in
    private const int GAP_X = 14;

    private const int GAP_Y = 44;

    // Ancestors shown above the person
    private const int GENERATIONS = 3;

    // Room around the drawing, for the arrows above the farthest ancestors and below the last descendants
    private const int MARGIN = 20;

    // The boxes and the lines of the tree, the unions of its couples (the parents of each ancestor on the line joining them, a spouse's under their box), each with the people leading from it to the person (line), and the size of the drawing, $trans writing the dates its boxes are sized for as the page prints them
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     *
     * @return array{width: int, height: int, boxWidth: int, boxHeight: int, boxes: list<array{x: int, y: int, person: Person, role: string, fill: string, up: bool, down: bool, line: list<Person>, given: string, surname: string}>, links: list<array{path: string, spouse: bool, people: array{Person, Person}, line: list<Person>}>, unions: list<array{x: int, y: int, family: Family, line: list<Person>}>}
     */
    public static function of(Person $person, FamilyTree $tree, \Closure $trans): array
    {
        $ancestors = $tree->ancestors($person);
        $above = 0;
        foreach (array_keys($ancestors) as $number) {
            $above = max($above, min(self::GENERATIONS, AncestorTree::generation($number) - 1));
        }

        // Slots are the centres of the boxes in box widths, measured from the person's own: ancestors share the width of the farthest generation shown, descendants the width of their grandchildren
        $slots = [];
        $span = 2 ** $above;
        foreach ($ancestors as $number => $ancestor) {
            $generation = AncestorTree::generation($number) - 1;
            if ($generation > $above) {
                continue;
            }
            $width = $span / 2 ** $generation;
            $slots[] = ['slot' => ($number - 2 ** $generation + 0.5) * $width - $span / 2, 'row' => $above - $generation, 'person' => $ancestor, 'role' => 0 === $generation ? 'root' : 'ancestor', 'number' => $number, 'rgb' => BranchPalette::ancestor($number, $ancestor->getSex()), 'up' => $generation === $above && self::hasParents($ancestor), 'down' => false, 'family' => null, 'line' => AncestorTree::lineIn($ancestors, $number)];
        }
        foreach ($tree->unions($person) as $index => $union) {
            if (null !== $union['spouse']) {
                $slots[] = ['slot' => $index + 1, 'row' => $above, 'person' => $union['spouse'], 'role' => 'spouse', 'number' => null, 'rgb' => BranchPalette::spouse(null), 'up' => self::hasParents($union['spouse']), 'down' => false, 'family' => $union['family'], 'line' => [$union['spouse'], $person]];
            }
        }
        [$descendants, $links] = self::descendants($person, $tree, $above);
        $slots = [...$slots, ...$descendants];

        $boxWidth = self::boxWidth(array_column($slots, 'person'), array_filter(array_column($slots, 'family')), $trans);
        $left = min(array_column($slots, 'slot'));
        $right = max(array_column($slots, 'slot'));
        $rows = max(array_column($slots, 'row')) + 1;
        $x = static fn (float $slot): int => (int) round(self::MARGIN + ($slot - $left) * ($boxWidth + self::GAP_X));
        $y = static fn (int $row): int => self::MARGIN + $row * (self::BOX_HEIGHT + self::GAP_Y);

        $boxes = [];
        $centres = [];
        $unions = [];
        foreach ($slots as $slot) {
            $boxes[] = ['x' => $x($slot['slot']), 'y' => $y($slot['row']), 'person' => $slot['person'], 'role' => $slot['role'], 'fill' => BranchPalette::hex($slot['rgb']), 'up' => $slot['up'], 'down' => $slot['down'], 'line' => $slot['line'], ...self::lines($slot['person'], $boxWidth)];
            if (null !== $slot['number']) {
                $centres[$slot['number']] = [$x($slot['slot']) + $boxWidth / 2, $y($slot['row'])];
            }
            if (null !== $slot['family']) {
                $unions[] = ['x' => (int) ($x($slot['slot']) + $boxWidth / 2), 'y' => $y($slot['row']) + self::BOX_HEIGHT + 14, 'family' => $slot['family'], 'line' => $slot['line']];
            }
        }

        return [
            'width' => (int) $x($right) + $boxWidth + self::MARGIN,
            'height' => $y($rows - 1) + self::BOX_HEIGHT + self::MARGIN,
            'boxWidth' => $boxWidth,
            'boxHeight' => self::BOX_HEIGHT,
            'boxes' => $boxes,
            'links' => [...self::ancestorLinks($centres, $ancestors), ...self::spouseLinks($boxes, $boxWidth), ...array_map(static fn (array $link): array => ['path' => self::path($link[0], $link[1], $x, $y, $boxWidth), 'spouse' => false, 'people' => [$link[0][2], $link[1][2]], 'line' => $link[2]], $links)],
            'unions' => [...$unions, ...self::parentUnions($centres, $ancestors)],
        ];
    }

    // The children and grandchildren of the person, a child above the middle of their own children, and the link from each parent down to each of theirs, each with the people leading up to the person
    /** @return array{0: list<array{slot: float, row: int, person: Person, role: string, number: null, rgb: list<float>, up: bool, down: bool, family: null, line: list<Person>}>, 1: list<array{array{float, int, Person}, array{float, int, Person}, list<Person>}>} */
    private static function descendants(Person $person, FamilyTree $tree, int $row): array
    {
        $children = $tree->children($person);
        $hues = BranchPalette::childHuesOf($children);
        $widths = array_map(static fn (Person $child): int => max(1, \count($tree->children($child))), $children);
        $start = -array_sum($widths) / 2;
        $slots = [];
        $links = [];
        foreach ($children as $index => $child) {
            $centre = $start + $widths[$index] / 2;
            $slots[] = ['slot' => $centre, 'row' => $row + 1, 'person' => $child, 'role' => 'descendant', 'number' => null, 'rgb' => BranchPalette::descendant($hues[$child->getXref()], 1, $child->getSex()), 'up' => false, 'down' => false, 'family' => null, 'line' => [$child, $person]];
            $links[] = [[0.0, $row, $person], [$centre, $row + 1, $child], [$child, $person]];
            foreach ($tree->children($child) as $offset => $grandchild) {
                $slots[] = ['slot' => $start + $offset + 0.5, 'row' => $row + 2, 'person' => $grandchild, 'role' => 'descendant', 'number' => null, 'rgb' => BranchPalette::descendant($hues[$child->getXref()], 2, $grandchild->getSex()), 'up' => false, 'down' => [] !== $tree->children($grandchild), 'family' => null, 'line' => [$grandchild, $child, $person]];
                $links[] = [[$centre, $row + 1, $child], [$start + $offset + 0.5, $row + 2, $grandchild], [$grandchild, $child, $person]];
            }
            $start += $widths[$index];
        }

        return [$slots, $links];
    }

    // A line from a parent's box down to a child's, turning halfway between the rows
    /**
     * @param array{float, int, Person} $parent
     * @param array{float, int, Person} $child
     * @param \Closure(float): int      $x
     * @param \Closure(int): int        $y
     */
    private static function path(array $parent, array $child, \Closure $x, \Closure $y, int $boxWidth): string
    {
        $half = $boxWidth / 2;
        $from = $x($parent[0]) + $half;
        $bottom = $y($parent[1]) + self::BOX_HEIGHT;
        $middle = $bottom + self::GAP_Y / 2;

        return sprintf('M%d %dV%dH%dV%d', $from, $bottom, $middle, $x($child[0]) + $half, $y($child[1]));
    }

    // The union of the parents of each ancestor shown under them, told on the line joining them
    /**
     * @param array<int, array{float|int, int}> $centres
     * @param array<int, Person>                $ancestors
     *
     * @return list<array{x: int, y: int, family: Family, line: list<Person>}>
     */
    private static function parentUnions(array $centres, array $ancestors): array
    {
        $unions = [];
        foreach ($centres as $number => [$centre, $top]) {
            $family = $ancestors[$number]->getParentFamily();
            if (null !== $family && (isset($centres[2 * $number]) || isset($centres[2 * $number + 1]))) {
                $unions[] = ['x' => (int) $centre, 'y' => (int) ($top - self::GAP_Y / 2 - 5), 'family' => $family, 'line' => [...AncestorTree::lineIn($ancestors, 2 * $number + 1), ...AncestorTree::lineIn($ancestors, 2 * $number)]];
            }
        }

        return $unions;
    }

    // A line from each ancestor shown up to their father and mother, turning halfway between the rows
    /**
     * @param array<int, array{float|int, int}> $centres
     * @param array<int, Person>                $ancestors
     *
     * @return list<array{path: string, spouse: bool, people: array{Person, Person}, line: list<Person>}>
     */
    private static function ancestorLinks(array $centres, array $ancestors): array
    {
        $links = [];
        foreach ($centres as $number => [$x, $top]) {
            foreach ([2 * $number, 2 * $number + 1] as $parent) {
                if (isset($centres[$parent])) {
                    [$parentX, $parentTop] = $centres[$parent];
                    $links[] = ['path' => sprintf('M%d %dV%dH%dV%d', $x, $top, $top - self::GAP_Y / 2, $parentX, $parentTop + self::BOX_HEIGHT), 'spouse' => false, 'people' => [$ancestors[$number], $ancestors[$parent]], 'line' => AncestorTree::lineIn($ancestors, $parent)];
                }
            }
        }

        return $links;
    }

    // A line from the person to each of their spouses, beside them on the same row
    /**
     * @param list<array{x: int, y: int, person: Person, role: string, fill: string, up: bool, down: bool, line: list<Person>, given: string, surname: string}> $boxes
     *
     * @return list<array{path: string, spouse: bool, people: array{Person, Person}, line: list<Person>}>
     */
    private static function spouseLinks(array $boxes, int $boxWidth): array
    {
        $root = array_values(array_filter($boxes, static fn (array $box): bool => 'root' === $box['role']))[0] ?? null;
        if (null === $root) {
            return [];
        }

        $links = [];
        foreach ($boxes as $box) {
            if ('spouse' === $box['role']) {
                $middle = $box['y'] + self::BOX_HEIGHT / 2;
                $links[] = ['path' => sprintf('M%d %dH%d', $root['x'] + $boxWidth, $middle, $box['x']), 'spouse' => true, 'people' => [$root['person'], $box['person']], 'line' => $box['line']];
            }
        }

        return $links;
    }

    // Whether the tree goes on above a person
    private static function hasParents(Person $person): bool
    {
        return null !== $person->getFather() || null !== $person->getMother();
    }

    // The width of the boxes of a drawing, that of its longest given names, surname or dates with the id, a box's own or those of the union told under it, within bounds
    /**
     * @param list<Person>                                        $people
     * @param array<int, Family>                                  $families
     * @param \Closure(string, array<string, int|string>): string $trans
     */
    private static function boxWidth(array $people, array $families, \Closure $trans): int
    {
        $dates = static fn (string $text): float => '' === $text ? 0.0 : (mb_strlen($text) * self::DATES_CHARACTER) + self::TICKS;
        $widest = max([
            ...array_map(static fn (Person $person): float => max(mb_strlen($person->getGivenNames()) * self::GIVEN_CHARACTER, mb_strlen($person->getSurname()) * self::SURNAME_CHARACTER, $dates(EventActs::details($person, $trans))), $people),
            ...array_map(static fn (Family $family): float => $dates('× ' . EventActs::unionDates($family, $trans)), $families),
        ]);

        return (int) min(self::MAX_WIDTH, max(self::MIN_WIDTH, ceil($widest) + 2 * self::PADDING));
    }

    // The given names and the surname in capitals, each on a line of its own, cut when even the widest box does not hold it
    /** @return array{given: string, surname: string} */
    private static function lines(Person $person, int $boxWidth): array
    {
        return [
            'given' => self::cut($person->getGivenNames(), $boxWidth, self::GIVEN_CHARACTER),
            'surname' => self::cut(mb_strtoupper($person->getSurname()), $boxWidth, self::SURNAME_CHARACTER),
        ];
    }

    // A text ending with « … » when longer than the box holds
    private static function cut(string $text, int $boxWidth, float $character): string
    {
        $room = (int) floor(($boxWidth - 2 * self::PADDING) / $character);

        return mb_strlen($text) > $room ? mb_substr($text, 0, max(1, $room - 1)) . '…' : $text;
    }
}
