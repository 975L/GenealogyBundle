<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The angle each ancestor takes on the wheel, following the known branches, those of a wheel already printed being kept wherever the tree lets them
final readonly class WheelSpans
{
    // How much a generation counts compared to the one below it
    private const float DECAY = 0.85;

    // How much of the width it would have on a new wheel a sector squeezed into a printed one may lose before its branch is laid out again
    private const float SQUEEZE = 0.75;

    // The first and last angle of each ancestor; next to a printed wheel, only the couples with a new parent are shared again, and everything above them
    /**
     * @param list<float>                     $radii     outer radius of each generation, from 0
     * @param float                           $narrowest the width under which a sector no longer holds a readable line (mm)
     * @param array<int, array{float, float}> $printed   the angles already printed, by Sosa number
     *
     * @return array<int, array{float, float}>
     */
    public static function of(AncestorTree $tree, array $radii, float $narrowest, array $printed = []): array
    {
        $weights = self::weights($tree);
        [$natural] = self::shared($tree, $weights);
        if ([] === $printed) {
            return $natural;
        }

        // Each pass frees the branches of the sectors squeezed one generation nearer to the centre, the whole wheel at worst
        $freed = [];
        do {
            $count = \count($freed);
            [$spans, $moved] = self::shared($tree, $weights, $printed, $freed);
            foreach (array_keys($moved) as $number) {
                $width = $radii[AncestorTree::generation($number) - 1] * ($spans[$number][1] - $spans[$number][0]);
                $wanted = $radii[AncestorTree::generation($number) - 1] * ($natural[$number][1] - $natural[$number][0]);
                if ($width < min($narrowest, $wanted * self::SQUEEZE)) {
                    $freed += self::branch($number, $moved);
                }
            }
        } while (\count($freed) > $count);

        return $spans;
    }

    // Each ancestor counts for one, plus their parents' weight lessened by the decay
    /** @return array<int, float> */
    private static function weights(AncestorTree $tree): array
    {
        $weights = [];
        foreach (array_reverse(array_keys($tree->people)) as $number) {
            $weights[$number] = 1 + self::DECAY * (($weights[2 * $number] ?? 0) + ($weights[2 * $number + 1] ?? 0));
        }

        return $weights;
    }

    // Father and mother share their child's angle by weight, the whole wheel starting at the bottom, or keep the angles printed; with them, the ancestors whose angle is not the printed one
    /**
     * @param array<int, float>               $weights
     * @param array<int, array{float, float}> $printed
     * @param array<int, true>                $freed   the children whose parents are shared again
     *
     * @return array{array<int, array{float, float}>, array<int, true>}
     */
    private static function shared(AncestorTree $tree, array $weights, array $printed = [], array $freed = []): array
    {
        $spans = [1 => [-1.5 * M_PI, 0.5 * M_PI]];
        $moved = [];
        foreach (array_keys($tree->people) as $number) {
            if (1 === $number) {
                continue;
            }
            $child = $number >> 1;
            if (!isset($moved[$child]) && !isset($freed[$child]) && self::isPrinted($tree, $child, $printed)) {
                $spans[$number] = $printed[$number];
                continue;
            }
            $moved[$number] = true;
            [$from, $to] = $spans[$child];
            $father = $weights[2 * $child] ?? 0;
            $share = ($to - $from) * $father / ($father + ($weights[2 * $child + 1] ?? 0));
            $spans[$number] = 0 === $number % 2 ? [$from, $from + $share] : [$from + $share, $to];
        }

        return [$spans, $moved];
    }

    // Whether every known parent of an ancestor was printed, one gone since leaving their place blank
    /** @param array<int, array{float, float}> $printed */
    private static function isPrinted(AncestorTree $tree, int $child, array $printed): bool
    {
        return array_all([2 * $child, 2 * $child + 1], static fn (int $parent): bool => !$tree->has($parent) || isset($printed[$parent]));
    }

    // The next couple to share again to widen a sector: the one holding the last ancestor of its line kept at its printed angle, none once the centre is reached
    /**
     * @param array<int, true> $moved
     *
     * @return array<int, true>
     */
    private static function branch(int $number, array $moved): array
    {
        while (isset($moved[$number])) {
            $number >>= 1;
        }

        return $number > 1 ? [$number >> 1 => true] : [];
    }
}
