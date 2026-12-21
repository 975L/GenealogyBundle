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
use c975L\GenealogyBundle\Enum\Sex;

// The colours shared by every chart drawn from a person: one hue per great-grandparent, cool on the father's side and warm on the mother's, each split darker or lighter by great-great-grandparent, and one hue per child for the descendants
final class BranchPalette
{
    // The hue in degrees of each great-grandparent's branch, by Sosa number
    public const array HUES = [8 => 215, 9 => 185, 10 => 150, 11 => 95, 12 => 35, 13 => 5, 14 => 330, 15 => 275];

    // The branches whose hue each child of the person takes, the eldest first, spread so that a few children stay far apart
    private const array CHILD_BRANCHES = [8, 12, 10, 14, 9, 13, 11, 15];

    // Grey of the person and of the parents, then of people outside the person's branches
    private const array GREYS = [1 => [0.933, 0.933, 0.933], 2 => [0.863, 0.863, 0.863]];
    private const array OUTSIDE = [0.88, 0.88, 0.88];

    // The height a legend of four lines takes, and the size of its text
    public const float LEGEND_HEIGHT = 36.0;
    private const float LEGEND_SIZE = 4.5;

    // The color of an ancestor by Sosa number: grey for the person and the parents, between two hues for a grandparent, then the great-grandparent's hue, a shade apart for men and women
    /** @return list<float> */
    public static function ancestor(int $number, Sex $sex): array
    {
        $generation = AncestorTree::generation($number);
        if ($generation < 3) {
            return self::GREYS[$generation];
        }
        $shade = $generation < 5 ? 0.0 : (1 === (($number >> ($generation - 5)) & 1) ? 0.04 : -0.04);

        return self::hsl(self::hue($number) ?? 0.0, Sex::Male === $sex ? 0.55 : 0.40, (Sex::Male === $sex ? 0.70 : 0.78) + $shade);
    }

    // The hue of an ancestor's branch, between the two great-grandparents' for a grandparent, none for the person and the parents
    public static function hue(int $number): ?float
    {
        $generation = AncestorTree::generation($number);

        return match (true) {
            $generation < 3 => null,
            3 === $generation => (self::HUES[2 * $number] + self::HUES[2 * $number + 1]) / 2,
            default => (float) self::HUES[$number >> ($generation - 4)],
        };
    }

    // The hue of each child of the person by xref, the eldest first, those with no known birth last
    /**
     * @param array<string, ?int> $children the birth year of each child by xref
     *
     * @return array<string, float>
     */
    public static function childHues(array $children): array
    {
        uksort($children, static fn (int | string $a, int | string $b): int => [$children[$a] ?? \PHP_INT_MAX, (string) $a] <=> [$children[$b] ?? \PHP_INT_MAX, (string) $b]);
        $hues = [];
        foreach (array_keys($children) as $index => $xref) {
            $hues[(string) $xref] = (float) self::HUES[self::CHILD_BRANCHES[$index % 8]];
        }

        return $hues;
    }

    // The hue of each of these children of the person by xref, as childHues() gives them
    /**
     * @param list<Person> $children
     *
     * @return array<string, float>
     */
    public static function childHuesOf(array $children): array
    {
        return self::childHues(array_combine(array_map(static fn (Person $child): string => $child->getXref(), $children), array_map(static fn (Person $child): ?int => $child->getBirthYear(), $children)));
    }

    // The color of a descendant of the person: the hue of the child they come from, lighter at each generation down, a shade apart for men and women
    /** @return list<float> */
    public static function descendant(float $hue, int $generation, Sex $sex): array
    {
        return self::hsl($hue, Sex::Male === $sex ? 0.55 : 0.40, min(0.9, (Sex::Male === $sex ? 0.70 : 0.78) + 0.04 * ($generation - 1)));
    }

    // The softer color of a relative descending from a branch without being an ancestor, grey when there is no branch
    /** @return list<float> */
    public static function collateral(?float $hue): array
    {
        return null === $hue ? self::OUTSIDE : self::hsl($hue, 0.30, 0.86);
    }

    // The palest color of someone only married into a branch, grey when there is no branch
    /** @return list<float> */
    public static function spouse(?float $hue): array
    {
        return null === $hue ? self::OUTSIDE : self::hsl($hue, 0.18, 0.91);
    }

    // The legend of the branches, the father's side in a first column and the mother's in a second past the widest line of the first, returning where it ends on the right
    /** @param array<int, array{list<float>, string}> $lines the color and text of each great-grandparent, by their place from 0 to 7 */
    public static function legend(PdfCanvas $canvas, array $lines, float $x, float $y, float $width): float
    {
        $first = array_map(static fn (array $line): float => PdfCanvas::textWidth($line[1], self::LEGEND_SIZE), array_filter($lines, static fn (int $index): bool => $index < 4, \ARRAY_FILTER_USE_KEY));
        $second = max($width / 2, 13 + max([0.0, ...$first]) + 8);
        $right = $x;
        foreach ($lines as $index => [$rgb, $text]) {
            $left = $x + ($index < 4 ? 0 : $second);
            $top = $y + ($index % 4) * 8;
            $canvas->fillColor($rgb)->strokeColor([0.27, 0.27, 0.27], 0.3)->rectangle($left, $top, 10, 6, 'B');
            $canvas->fillColor([0.0, 0.0, 0.0])->text($text, $left + 13, $top + 4.8, self::LEGEND_SIZE, 0, false, 'start');
            $right = max($right, $left + 13 + PdfCanvas::textWidth($text, self::LEGEND_SIZE));
        }

        return $right;
    }

    // A color as written in SVG and CSS
    /** @param list<float> $rgb */
    public static function hex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', array_map(static fn (float $value): int => (int) round(255 * $value), $rgb));
    }

    // Red, green and blue between 0 and 1 from a hue in degrees, a saturation and a lightness
    /** @return list<float> */
    public static function hsl(float $hue, float $saturation, float $lightness): array
    {
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $sector = $hue / 60;
        $second = $chroma * (1 - abs(fmod($sector, 2) - 1));
        $rgb = match ((int) $sector % 6) {
            0 => [$chroma, $second, 0.0],
            1 => [$second, $chroma, 0.0],
            2 => [0.0, $chroma, $second],
            3 => [0.0, $second, $chroma],
            4 => [$second, 0.0, $chroma],
            default => [$chroma, 0.0, $second],
        };
        $light = $lightness - $chroma / 2;

        return array_map(static fn (float $value): float => round($value + $light, 3), $rgb);
    }
}
