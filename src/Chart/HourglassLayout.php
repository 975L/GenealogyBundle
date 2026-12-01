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
use c975L\GenealogyBundle\Entity\Person;

// The tree around a person laid out as an hourglass, in pixels for an SVG: three generations of ancestors above, the person and their spouses in the middle, children and grandchildren below, each box holding the given names, the surname and the years on three lines, as wide as the longest of them, an arrow when the tree goes on beyond it, and the lines joining parents to children
class HourglassLayout
{
    // The narrowest and widest a box gets, its width being that of the longest given names or surname of the drawing, and its height for the three lines
    private const int MIN_WIDTH = 100;

    private const int MAX_WIDTH = 200;

    public const int BOX_HEIGHT = 58;

    // Width of a character of the given names and of the surname written in capitals, at the size the names are written in, and the room left on each side
    private const float GIVEN_CHARACTER = 6.4;

    private const float SURNAME_CHARACTER = 8.4;

    private const int PADDING = 10;

    // Room between two boxes of a row, and between two rows for the lines to turn in
    private const int GAP_X = 14;

    private const int GAP_Y = 44;

    // Ancestors shown above the person
    private const int GENERATIONS = 3;

    // Room around the drawing, for the arrows above the farthest ancestors and below the last descendants
    private const int MARGIN = 20;

    // The boxes and the lines of the tree, and the size of the drawing
    /** @return array{width: int, height: int, boxWidth: int, boxHeight: int, boxes: list<array{x: int, y: int, person: Person, role: string, up: bool, down: bool, given: string, surname: string}>, links: list<array{path: string, spouse: bool}>} */
    public static function of(Person $person, FamilyTree $tree): array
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
            $slots[] = ['slot' => ($number - 2 ** $generation + 0.5) * $width - $span / 2, 'row' => $above - $generation, 'person' => $ancestor, 'role' => 0 === $generation ? 'root' : 'ancestor', 'number' => $number, 'up' => $generation === $above && self::hasParents($ancestor), 'down' => false];
        }
        foreach ($tree->unions($person) as $index => $union) {
            if (null !== $union['spouse']) {
                $slots[] = ['slot' => $index + 1, 'row' => $above, 'person' => $union['spouse'], 'role' => 'spouse', 'number' => null, 'up' => self::hasParents($union['spouse']), 'down' => false];
            }
        }
        [$descendants, $links] = self::descendants($person, $tree, $above);
        $slots = [...$slots, ...$descendants];

        $boxWidth = self::boxWidth(array_column($slots, 'person'));
        $left = min(array_column($slots, 'slot'));
        $right = max(array_column($slots, 'slot'));
        $rows = max(array_column($slots, 'row')) + 1;
        $x = static fn (float $slot): int => (int) round(self::MARGIN + ($slot - $left) * ($boxWidth + self::GAP_X));
        $y = static fn (int $row): int => self::MARGIN + $row * (self::BOX_HEIGHT + self::GAP_Y);

        $boxes = [];
        $centres = [];
        foreach ($slots as $slot) {
            $boxes[] = ['x' => $x($slot['slot']), 'y' => $y($slot['row']), 'person' => $slot['person'], 'role' => $slot['role'], 'up' => $slot['up'], 'down' => $slot['down'], ...self::lines($slot['person'], $boxWidth)];
            if (null !== $slot['number']) {
                $centres[$slot['number']] = [$x($slot['slot']) + $boxWidth / 2, $y($slot['row'])];
            }
        }

        return [
            'width' => (int) $x($right) + $boxWidth + self::MARGIN,
            'height' => $y($rows - 1) + self::BOX_HEIGHT + self::MARGIN,
            'boxWidth' => $boxWidth,
            'boxHeight' => self::BOX_HEIGHT,
            'boxes' => $boxes,
            'links' => [...self::ancestorLinks($centres), ...self::spouseLinks($boxes, $boxWidth), ...array_map(static fn (array $link): array => ['path' => self::path($link[0], $link[1], $x, $y, $boxWidth), 'spouse' => false], $links)],
        ];
    }

    // The children and grandchildren of the person, a child above the middle of their own children, and the links from each parent down to theirs
    /** @return array{0: list<array{slot: float, row: int, person: Person, role: string, number: null, up: bool, down: bool}>, 1: list<array{0: array{float, int}, 1: list<array{float, int}>}>} */
    private static function descendants(Person $person, FamilyTree $tree, int $row): array
    {
        $children = $tree->children($person);
        $widths = array_map(static fn (Person $child): int => max(1, \count($tree->children($child))), $children);
        $start = -array_sum($widths) / 2;
        $slots = [];
        $links = [];
        $childCentres = [];
        foreach ($children as $index => $child) {
            $centre = $start + $widths[$index] / 2;
            $slots[] = ['slot' => $centre, 'row' => $row + 1, 'person' => $child, 'role' => 'descendant', 'number' => null, 'up' => false, 'down' => false];
            $childCentres[] = [$centre, $row + 1];
            $grandCentres = [];
            foreach ($tree->children($child) as $offset => $grandchild) {
                $slots[] = ['slot' => $start + $offset + 0.5, 'row' => $row + 2, 'person' => $grandchild, 'role' => 'descendant', 'number' => null, 'up' => false, 'down' => [] !== $tree->children($grandchild)];
                $grandCentres[] = [$start + $offset + 0.5, $row + 2];
            }
            if ([] !== $grandCentres) {
                $links[] = [[$centre, $row + 1], $grandCentres];
            }
            $start += $widths[$index];
        }
        if ([] !== $childCentres) {
            $links[] = [[0.0, $row], $childCentres];
        }

        return [$slots, $links];
    }

    // A line from a parent's box down to each of their children's, turning halfway between the rows
    /**
     * @param array{float, int}       $parent
     * @param list<array{float, int}> $children
     * @param \Closure(float): int    $x
     * @param \Closure(int): int      $y
     */
    private static function path(array $parent, array $children, \Closure $x, \Closure $y, int $boxWidth): string
    {
        $half = $boxWidth / 2;
        $from = $x($parent[0]) + $half;
        $bottom = $y($parent[1]) + self::BOX_HEIGHT;
        $middle = $bottom + self::GAP_Y / 2;
        $path = sprintf('M%d %dV%d', $from, $bottom, $middle);
        foreach ($children as $child) {
            $path .= sprintf('M%d %dH%dV%d', $from, $middle, $x($child[0]) + $half, $y($child[1]));
        }

        return $path;
    }

    // A line from each ancestor shown up to their father and mother, turning halfway between the rows
    /**
     * @param array<int, array{float|int, int}> $centres
     *
     * @return list<array{path: string, spouse: bool}>
     */
    private static function ancestorLinks(array $centres): array
    {
        $links = [];
        foreach ($centres as $number => [$x, $top]) {
            $parents = array_filter([$centres[2 * $number] ?? null, $centres[2 * $number + 1] ?? null]);
            if ([] === $parents) {
                continue;
            }
            $middle = $top - self::GAP_Y / 2;
            $path = sprintf('M%d %dV%d', $x, $top, $middle);
            foreach ($parents as [$parentX, $parentTop]) {
                $path .= sprintf('M%d %dH%dV%d', $x, $middle, $parentX, $parentTop + self::BOX_HEIGHT);
            }
            $links[] = ['path' => $path, 'spouse' => false];
        }

        return $links;
    }

    // A line from the person to each of their spouses, beside them on the same row
    /**
     * @param list<array{x: int, y: int, person: Person, role: string, up: bool, down: bool, given: string, surname: string}> $boxes
     *
     * @return list<array{path: string, spouse: bool}>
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
                $links[] = ['path' => sprintf('M%d %dH%d', $root['x'] + $boxWidth, $middle, $box['x']), 'spouse' => true];
            }
        }

        return $links;
    }

    // Whether the tree goes on above a person
    private static function hasParents(Person $person): bool
    {
        return null !== $person->getFather() || null !== $person->getMother();
    }

    // The width of the boxes of a drawing, that of its longest given names or surname, within bounds
    /** @param list<Person> $people */
    private static function boxWidth(array $people): int
    {
        $widest = max(array_map(static fn (Person $person): float => max(mb_strlen($person->getGivenNames()) * self::GIVEN_CHARACTER, mb_strlen($person->getSurname()) * self::SURNAME_CHARACTER), $people));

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
