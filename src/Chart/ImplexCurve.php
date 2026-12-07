<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The implexes of an ancestry laid out on a picture of a given size: per generation, a bar of the Sosa numbers known beside a bar of the different people, on a logarithmic scale where the places of a full tree draw a straight line, and the implex rate as a curve read on a scale of its own
final class ImplexCurve
{
    // The room left around the plot for the scales and the generations, none on a preview drawn without words
    private const array MARGINS = ['left' => 56, 'right' => 48, 'top' => 16, 'bottom' => 36];

    // The positions of everything drawn, in the units of the picture
    /**
     * @param list<array{generation: int, possible: int, known: int, distinct: int, implex: float}> $generations
     *
     * @return array{width: int, height: int, labels: bool, left: float, right: float, top: float, bottom: float, scale: list<array{y: float, value: int}>, rates: list<array{y: float, value: int}>, bars: list<array{generation: int, x: float, width: float, known: float, distinct: float, label: bool}>, possible: string, implex: string, dots: list<array{x: float, y: float}>}
     */
    public static function of(array $generations, int $width, int $height, bool $labels = true): array
    {
        $margins = $labels ? self::MARGINS : ['left' => 4, 'right' => 4, 'top' => 4, 'bottom' => 4];
        $left = (float) $margins['left'];
        $right = (float) ($width - $margins['right']);
        $top = (float) $margins['top'];
        $bottom = (float) ($height - $margins['bottom']);
        $decades = max(1, (int) ceil(log10(max(array_column($generations, 'possible') ?: [1]))));
        $count = max(1, \count($generations));
        $step = ($right - $left) / $count;
        $at = static fn (int $value): float => round($bottom - log10(max($value, 1)) / $decades * ($bottom - $top), 1);
        $rate = static fn (float $rate): float => round($bottom - $rate / 100 * ($bottom - $top), 1);
        $centre = static fn (int $index): float => round($left + ($index + 0.5) * $step, 1);

        $bars = [];
        $possible = [];
        $implex = [];
        $dots = [];
        foreach ($generations as $index => $generation) {
            $x = $centre($index);
            $bars[] = ['generation' => $generation['generation'], 'x' => $x, 'width' => round(max(1.5, $step * 0.36), 1), 'known' => $at($generation['known']), 'distinct' => $at($generation['distinct']), 'label' => $labels && ($step >= 24 || 1 === $generation['generation'] % 2)];
            $possible[] = $x . ',' . $at($generation['possible']);
            $implex[] = $x . ',' . $rate($generation['implex']);
            $dots[] = ['x' => $x, 'y' => $rate($generation['implex'])];
        }

        return [
            'width' => $width,
            'height' => $height,
            'labels' => $labels,
            'left' => $left,
            'right' => $right,
            'top' => $top,
            'bottom' => $bottom,
            'scale' => array_map(static fn (int $power): array => ['y' => $at(10 ** $power), 'value' => 10 ** $power], range(0, $decades)),
            'rates' => array_map(static fn (int $value): array => ['y' => $rate($value), 'value' => $value], [0, 50, 100]),
            'bars' => $bars,
            'possible' => implode(' ', $possible),
            'implex' => implode(' ', $implex),
            'dots' => $dots,
        ];
    }
}
