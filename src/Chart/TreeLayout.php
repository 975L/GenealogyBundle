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

// A tree laid out sideways in millimetres for a PDF, a generation per column: the person on the left and every ancestor or every descendant to the right, or both as an hourglass, the ancestors then on the left; the last people of each branch stacked one under the other, everyone else facing the middle of their own, joined by elbowed lines
final readonly class TreeLayout
{
    public const string ANCESTORS = 'ascendants';

    public const string DESCENDANTS = 'descendants';

    public const string HOURGLASS = 'sablier';

    public const array KINDS = [self::ANCESTORS, self::DESCENDANTS, self::HOURGLASS];

    // Sizes of the name and of the lines under it, the room inside a box, and the narrowest and widest a box gets (mm)
    public const float NAME_SIZE = 3.0;

    public const float DETAIL_SIZE = 2.4;

    private const float PADDING = 2.0;

    private const float MIN_WIDTH = 40.0;

    private const float MAX_WIDTH = 75.0;

    // Room between two columns for the lines to turn in, and between two boxes of a column
    private const float GAP_X = 10.0;

    private const float GAP_Y = 2.5;

    // The room a tick takes beside a date, in sizes of its line, and its green
    private const float TICK = 1.0;

    public const array TICK_COLOR = [0.13, 0.55, 0.3];

    /**
     * @param list<array{x: float, y: float, uid: string, rgb: list<float>, lines: list<array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}>}> $boxes
     * @param list<array{float, float, float, float}>                                                                                                                                    $links
     * @param array{float, float, float, float}                                                                                                                                          $extent
     */
    private function __construct(
        public array $boxes,
        public array $links,
        public float $boxWidth,
        public float $boxHeight,
        public array $extent,
    ) {
    }

    // The tree of a kind around a person, $trans writing a text of the bundle in the reader's language, $act giving the address of the record attesting a date of a person or a family (EventActs::url()), no tick drawn without it
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param (\Closure(Person|Family, string): ?string)|null     $act
     */
    public static function of(string $kind, Person $person, FamilyTree $tree, \Closure $trans, ?\Closure $act = null): self
    {
        $act ??= static fn (Person | Family $record, string $date): ?string => null;
        $placed = [];
        if (self::DESCENDANTS !== $kind) {
            $ancestors = AncestorTree::of($person);
            $placed = self::subtree(self::ancestorNode($ancestors, 1, self::firstNumbers($ancestors)), 0, self::HOURGLASS === $kind ? -1 : 1)['entries'];
        }
        if (self::ANCESTORS !== $kind) {
            $seen = [];
            $placed = self::withDescendants($placed, self::descendantNodes($tree, $person, $seen, self::HOURGLASS === $kind ? 1 : null), self::HOURGLASS === $kind);
        }

        return self::drawn($placed, $tree, $trans, $act);
    }

    // The smallest Sosa number of each ancestor, the one their branch is drawn under, an ancestor met again further only pointing to it
    /** @return array<int, int> */
    private static function firstNumbers(AncestorTree $ancestors): array
    {
        $first = [];
        foreach ($ancestors->people as $number => $ancestor) {
            $first[spl_object_id($ancestor)] ??= $number;
        }

        return $first;
    }

    // Each ancestor and their known parents, father first, by their Sosa numbers; an ancestor met again by another branch (implex) drawn alone, pointing to their first number
    /**
     * @param array<int, int> $first
     *
     * @return array{person: Person, number: ?int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>}
     */
    private static function ancestorNode(AncestorTree $ancestors, int $number, array $first): array
    {
        $person = $ancestors->people[$number];
        $same = $first[spl_object_id($person)] < $number ? $first[spl_object_id($person)] : null;
        $parents = null === $same ? array_values(array_filter([2 * $number, 2 * $number + 1], $ancestors->has(...))) : [];

        // A father tells the union of the couple, read in the parents' family of their child
        $union = $number >= 2 && 0 === $number % 2 ? $ancestors->people[intdiv($number, 2)]->getParentFamily() : null;

        return ['person' => $person, 'number' => $number, 'same' => $same, 'spouses' => false, 'union' => $union, 'children' => array_map(static fn (int $parent): array => self::ancestorNode($ancestors, $parent, $first), $parents)];
    }

    // A person and their children: one box for a single union, a box per couple for several, each with the spouse's box under it and leading to the children of that couple; one met again by another line (implex), or their own descendant, drawn alone and saying their branch is shown elsewhere
    /**
     * @param array<int, true> $seen
     *
     * @return list<array{person: Person, number: ?int, hue: ?float, generation: int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>}>
     */
    private static function descendantNodes(FamilyTree $tree, Person $person, array &$seen, ?int $number = null, ?float $hue = null, int $generation = 0): array
    {
        if (isset($seen[spl_object_id($person)])) {
            return [['person' => $person, 'number' => $number, 'hue' => $hue, 'generation' => $generation, 'same' => 0, 'spouses' => true, 'children' => []]];
        }

        // Loops and not array_map: an arrow function would mark the people seen in a copy of the list
        $seen[spl_object_id($person)] = true;
        $unions = $tree->unions($person);
        $hues = 0 === $generation ? BranchPalette::childHuesOf($tree->children($person)) : [];
        $nodes = [];
        foreach ([] === $unions ? [null] : $unions as $couple) {
            $children = [];
            foreach (null === $couple ? [] : FamilyTree::childrenOf([$couple]) as $child) {
                $children = [...$children, ...self::descendantNodes($tree, $child, $seen, null, $hues[$child->getXref()] ?? $hue, $generation + 1)];
            }
            $nodes[] = ['person' => $person, 'number' => $number, 'hue' => $hue, 'generation' => $generation, 'same' => null, 'spouses' => true, 'children' => $children] + (null === $couple ? [] : ['couple' => $couple]);
        }

        return $nodes;
    }

    // The descendants laid out to the right, moved up or down so that the person meets their ancestors' row, the person's box drawn once, or once per couple stacked in the person's column, joined by a bar on the ancestors' side of an hourglass
    /**
     * @param list<array<string, mixed>>                                                                                                                                                   $placed
     * @param list<array{person: Person, number: ?int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>}> $nodes
     *
     * @return list<array<string, mixed>>
     */
    private static function withDescendants(array $placed, array $nodes, bool $bar): array
    {
        if (1 === \count($nodes)) {
            ['entries' => $descendants, 'row' => $root] = self::subtree($nodes[0], 0, 1);
        } else {
            // The couples laid out as the children of a person standing a column before, then moved into the person's own column
            ['entries' => $entries, 'row' => $root] = self::subtree(['children' => $nodes] + $nodes[0], 0, 1);
            $couples = array_pop($entries);
            $descendants = array_map(static fn (array $entry): array => ['column' => $entry['column'] - 1] + $entry, $entries);
            if ($bar) {
                $descendants[] = ['column' => 0, 'childRows' => [], 'box' => false, 'bar' => $couples['childRows']] + $couples;
            }
        }
        if ([] === $placed) {
            return $descendants;
        }

        // The ancestors' own box of the person given up for the one naming their spouses
        $shift = $placed[array_key_last($placed)]['row'] - $root;
        $placed[array_key_last($placed)]['box'] = false;

        return [...$placed, ...self::shifted($descendants, $shift)];
    }

    // A person and their branch laid out from their own row: each branch after the first moved down only as far as needed for none of its generations to meet the branches before it, the person facing the middle of their own; rows relative to the person, with the highest and lowest row each generation of the branch takes
    /**
     * @param array{person: Person, number: ?int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>} $node
     *
     * @return array{entries: list<array<string, mixed>>, contour: array<int, array{float, float}>, row: float}
     */
    private static function subtree(array $node, int $depth, int $side): array
    {
        $entries = [];
        $contour = [];
        $childRows = [];
        foreach ($node['children'] as $child) {
            $branch = self::subtree($child, $depth + 1, $side);
            $offset = self::offset($contour, $branch['contour']);
            $entries = [...$entries, ...self::shifted($branch['entries'], $offset)];
            foreach ($branch['contour'] as $generation => [$top, $bottom]) {
                $contour[$generation] = [min($contour[$generation][0] ?? INF, $top + $offset), max($contour[$generation][1] ?? -INF, $bottom + $offset)];
            }
            $childRows[] = $branch['row'] + $offset;
        }
        // A couple takes two rows, the spouse under the person, its middle facing the middle of its children
        $span = null !== ($node['couple']['spouse'] ?? null) ? 2 : 1;
        $row = [] === $childRows ? 0.0 : ($childRows[0] + $childRows[array_key_last($childRows)]) / 2 - ($span - 1) / 2;
        $contour[$depth] = [$row, $row + $span - 1];
        $entries[] = ['node' => $node, 'column' => $side * $depth, 'side' => $side, 'row' => $row, 'span' => $span, 'childRows' => $childRows, 'box' => true];

        return ['entries' => $entries, 'contour' => $contour, 'row' => $row];
    }

    // How far down a branch goes for each of its generations to stand at least a row under the branches already laid out
    /**
     * @param array<int, array{float, float}> $laid
     * @param array<int, array{float, float}> $branch
     */
    private static function offset(array $laid, array $branch): float
    {
        $offset = 0.0;
        foreach ($branch as $generation => [$top]) {
            if (isset($laid[$generation])) {
                $offset = max($offset, $laid[$generation][1] + 1 - $top);
            }
        }

        return $offset;
    }

    // Entries moved down by some rows, with the rows of the people they lead to
    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return list<array<string, mixed>>
     */
    private static function shifted(array $entries, float $rows): array
    {
        return 0.0 === $rows ? $entries : array_map(static fn (array $entry): array => ['row' => $entry['row'] + $rows, 'childRows' => array_map(static fn (float $child): float => $child + $rows, $entry['childRows'])] + (isset($entry['bar']) ? ['bar' => array_map(static fn (float $couple): float => $couple + $rows, $entry['bar'])] : []) + $entry, $entries);
    }

    // The boxes and their lines in millimetres, every box as wide as the longest of its texts and as high as the most lines one holds
    /**
     * @param list<array<string, mixed>>                          $placed
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param \Closure(Person|Family, string): ?string            $act
     */
    private static function drawn(array $placed, FamilyTree $tree, \Closure $trans, \Closure $act): self
    {
        $texts = array_map(static fn (array $entry): array => self::texts($entry['node'], $trans, $act), $placed);
        $partners = array_map(static fn (array $entry): array => null !== ($entry['node']['couple']['spouse'] ?? null) ? self::partnerTexts($entry['node']['couple'], $trans, $act) : [], $placed);
        $all = [...$texts, ...array_filter($partners)];
        $widest = max(array_map(static fn (array $lines): float => max(array_map(self::width(...), $lines)), $all));
        $width = min(self::MAX_WIDTH, max(self::MIN_WIDTH, $widest + 2 * self::PADDING));
        $height = self::boxHeight(max(array_map(\count(...), $all)));
        $x = static fn (int $column): float => $column * ($width + self::GAP_X);
        $y = static fn (float $row): float => $row * ($height + self::GAP_Y);

        $boxes = [];
        $links = [];
        foreach ($placed as $index => $entry) {
            if ($entry['box']) {
                $boxes[] = ['x' => $x($entry['column']), 'y' => $y($entry['row']), 'uid' => $entry['node']['person']->getUid(), 'rgb' => self::color($entry['node']), 'lines' => array_map(static fn (array $line): array => self::fitted($line, $width - 2 * self::PADDING), $texts[$index])];
            }
            if ($entry['box'] && [] !== $partners[$index]) {
                $spouse = $entry['node']['couple']['spouse'];
                $boxes[] = ['x' => $x($entry['column']), 'y' => $y($entry['row'] + 1), 'uid' => $spouse->getUid(), 'rgb' => BranchPalette::spouse($entry['node']['hue'] ?? null), 'lines' => array_map(static fn (array $line): array => self::fitted($line, $width - 2 * self::PADDING), $partners[$index])];
            }
            $links = [...$links, ...self::links($entry, $x, $y, $width, $height)];
        }
        $columns = array_column($placed, 'column');
        $rows = array_map(static fn (array $entry): float => $entry['row'] + ($entry['span'] ?? 1) - 1, $placed);

        return new self($boxes, $links, $width, $height, [$x(min($columns)), $y(min(array_column($placed, 'row'))), $x(max($columns)) + $width, $y(max($rows)) + $height]);
    }

    // The height of a box holding a name and so many lines in all
    public static function boxHeight(int $lines): float
    {
        return 2 * self::PADDING + self::NAME_SIZE + ($lines - 1) * self::DETAIL_SIZE * 1.3;
    }

    // The baseline of a line of a box, from its top
    public static function baseline(int $index): float
    {
        return self::PADDING + self::NAME_SIZE * 0.8 + $index * self::DETAIL_SIZE * 1.3;
    }

    // The width of a line, its ticks counted
    /** @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line */
    public static function width(array $line): float
    {
        return array_sum(array_map(static fn (array $part): float => isset($part['act']) ? self::TICK * $line['size'] : PdfCanvas::textWidth($part['text'] ?? '', $line['size'], $line['bold']), $line['parts']));
    }

    // A line cut with « … » when wider than the room given; one holding a tick only cut in the text after its last tick, the dates kept whole beside their ticks
    /**
     * @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line
     *
     * @return array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}
     */
    private static function fitted(array $line, float $room): array
    {
        if ([] !== array_filter($line['parts'], static fn (array $part): bool => isset($part['act']))) {
            return self::fittedTail($line, $room);
        }
        $text = self::cut($line['text'], $line['size'], $line['bold'], $room);

        return ['text' => $text, 'parts' => [['text' => $text]]] + $line;
    }

    // A line holding ticks with its last text cut to the room the parts before it leave, the id or the branch shown elsewhere after the dates, never wide enough to be cut themselves
    /**
     * @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line
     *
     * @return array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}
     */
    private static function fittedTail(array $line, float $room): array
    {
        $last = array_key_last($line['parts']);
        if (self::width($line) <= $room || !isset($line['parts'][$last]['text'])) {
            return $line;
        }
        $parts = $line['parts'];
        $before = self::width(['parts' => \array_slice($parts, 0, -1)] + $line);
        $parts[$last] = ['text' => self::cut($parts[$last]['text'], $line['size'], $line['bold'], max(0.0, $room - $before))];

        return ['text' => implode('', array_column($parts, 'text')), 'parts' => $parts] + $line;
    }

    // A line of a box: its text alone, or texts and ticks one after the other
    /**
     * @param list<array{text?: string, act?: string}> $parts
     *
     * @return array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}
     */
    public static function line(array $parts, float $size, bool $bold = false): array
    {
        $parts = array_values(array_filter($parts, static fn (array $part): bool => '' !== ($part['text'] ?? $part['act'] ?? '')));

        return ['text' => implode('', array_column($parts, 'text')), 'size' => $size, 'bold' => $bold, 'parts' => $parts];
    }

    // Dates between two ticks, the first before its date and the last after its own when a record attests them
    /** @return list<array{text?: string, act?: string}> */
    public static function dated(string $dates, ?string $first, ?string $last): array
    {
        return '' === $dates ? [] : [['act' => (string) $first], ['text' => $dates], ['act' => (string) $last]];
    }

    // The name, the dates ticked and the id, the union of an ancestor couple on the father's box, each couple a descendant formed on a line of its own with its dates, the one couple of a box drawn per couple, where to look for someone met again
    /**
     * @param array{person: Person, number: ?int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>} $node
     * @param \Closure(string, array<string, int|string>): string                                                                                                                    $trans
     * @param \Closure(Person|Family, string): ?string                                                                                                                               $act
     *
     * @return list<array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}>
     */
    private static function texts(array $node, \Closure $trans, \Closure $act): array
    {
        $person = $node['person'];
        $same = match ($node['same']) {
            null => '',
            0 => $trans('chart.tree_seen_elsewhere', []),
            default => $trans('chart.tree_same_as', []),
        };
        $dates = EventActs::lifeSpan($person, $trans);
        $rest = implode(' · ', array_filter([$person->getReference(), $same]));
        $lines = [
            self::line([['text' => $person->getFullName()]], self::NAME_SIZE, true),
            self::line([...self::dated($dates, $act($person, 'birth'), $act($person, 'death')), ['text' => ('' !== $dates && '' !== $rest ? ' · ' : '') . $rest]], self::DETAIL_SIZE),
        ];
        $union = $node['union'] ?? null;
        $unionDates = null !== $union ? EventActs::unionDates($union, $trans) : '';
        if (null !== $union && '' !== $unionDates) {
            $lines[] = self::line([['text' => '× '], ...self::dated($unionDates, $act($union, 'marriage'), $act($union, 'divorce'))], self::DETAIL_SIZE);
        }
        // A couple whose spouse is unknown tells its dates on the person's box, the spouse's own box telling them otherwise
        $couple = $node['couple'] ?? null;
        $coupleDates = null !== $couple && null === $couple['spouse'] ? EventActs::unionDates($couple['family'], $trans) : '';
        if (null !== $couple && '' !== $coupleDates) {
            $lines[] = self::line([['text' => '× '], ...self::dated($coupleDates, $act($couple['family'], 'marriage'), $act($couple['family'], 'divorce'))], self::DETAIL_SIZE);
        }

        return $lines;
    }

    // The box of a spouse under the person: their name, their dates ticked with their id, and the dates of the union ticked
    /**
     * @param array{spouse: ?Person, family: Family}              $couple
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param \Closure(Person|Family, string): ?string            $act
     *
     * @return list<array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}>
     */
    private static function partnerTexts(array $couple, \Closure $trans, \Closure $act): array
    {
        $spouse = $couple['spouse'] ?? throw new \LogicException('A couple without a spouse has no box of its own.');
        $dates = EventActs::lifeSpan($spouse, $trans);
        $union = EventActs::unionDates($couple['family'], $trans);
        $lines = [
            self::line([['text' => '× ' . $spouse->getFullName()]], self::NAME_SIZE, true),
            self::line([...self::dated($dates, $act($spouse, 'birth'), $act($spouse, 'death')), ['text' => ('' !== $dates ? ' · ' : '') . $spouse->getReference()]], self::DETAIL_SIZE),
        ];
        if ('' !== $union) {
            $lines[] = self::line([['text' => '× '], ...self::dated($union, $act($couple['family'], 'marriage'), $act($couple['family'], 'divorce'))], self::DETAIL_SIZE);
        }

        return $lines;
    }

    // An ancestor in their branch's hue as on the wheel, a descendant in the hue of the child they come from, the person grey
    /**
     * @param array{person: Person, number: ?int, hue?: ?float, generation?: int, same: ?int, spouses: bool, union?: ?Family, couple?: array{spouse: ?Person, family: Family}, children: list<array<string, mixed>>} $node
     *
     * @return list<float>
     */
    private static function color(array $node): array
    {
        return match (true) {
            null !== $node['number'] => BranchPalette::ancestor($node['number'], $node['person']->getSex()),
            null !== ($node['hue'] ?? null) => BranchPalette::descendant($node['hue'], $node['generation'] ?? 1, $node['person']->getSex()),
            default => BranchPalette::ancestor(1, $node['person']->getSex()),
        };
    }

    // The elbowed lines from a box to each of the boxes of the next column it leads to, turning halfway between the columns
    /**
     * @param array<string, mixed>   $entry
     * @param \Closure(int): float   $x
     * @param \Closure(float): float $y
     *
     * @return list<array{float, float, float, float}>
     */
    private static function links(array $entry, \Closure $x, \Closure $y, float $width, float $height): array
    {
        // The bar joining the boxes of the person's couples, which their ancestors' line meets
        if (isset($entry['bar'])) {
            return [[$x(0), $y(min($entry['bar'])) + $height / 2, $x(0), $y(max($entry['bar'])) + $height / 2]];
        }
        // A couple joined on the side of its children, its line to them leaving from between the two boxes
        $span = $entry['span'] ?? 1;
        $right = $x($entry['column']) + $width;
        $couple = 2 === $span ? [[$right, $y($entry['row']) + $height / 2, $right + self::GAP_X / 4, $y($entry['row']) + $height / 2], [$right, $y($entry['row'] + 1) + $height / 2, $right + self::GAP_X / 4, $y($entry['row'] + 1) + $height / 2], [$right + self::GAP_X / 4, $y($entry['row']) + $height / 2, $right + self::GAP_X / 4, $y($entry['row'] + 1) + $height / 2]] : [];
        if ([] === $entry['childRows']) {
            return $couple;
        }

        $from = 2 === $span ? $right + self::GAP_X / 4 : $x($entry['column']) + (1 === $entry['side'] ? $width : 0.0);
        $to = $x($entry['column'] + $entry['side']) + (1 === $entry['side'] ? 0.0 : $width);
        $middle = ($from + $to) / 2;
        $centre = static fn (float $row): float => $y($row) + $height / 2;
        $first = $centre($entry['childRows'][0]);
        $last = $centre($entry['childRows'][array_key_last($entry['childRows'])]);
        $start = $centre($entry['row'] + ($span - 1) / 2);
        $links = [...$couple, [$from, $start, $middle, $start], [$middle, min($first, $last, $start), $middle, max($first, $last, $start)]];
        foreach ($entry['childRows'] as $row) {
            $links[] = [$middle, $centre($row), $to, $centre($row)];
        }

        return $links;
    }

    // A text ending with « … » when wider than the room given
    public static function cut(string $text, float $size, bool $bold, float $room): string
    {
        if (PdfCanvas::textWidth($text, $size, $bold) <= $room) {
            return $text;
        }
        while ('' !== $text && PdfCanvas::textWidth($text . '…', $size, $bold) > $room) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text) . '…';
    }
}
