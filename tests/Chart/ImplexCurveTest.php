<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ImplexCurve;
use PHPUnit\Framework\TestCase;

// The curve of the implexes: a bar pair per generation inside the plot, the places of a full tree on a straight line of the logarithmic scale, the rate on its own scale, no words on a preview
class ImplexCurveTest extends TestCase
{
    public function testTheCurveOfAFoldingTree(): void
    {
        $curve = ImplexCurve::of(self::generations(), 960, 380);

        $this->assertCount(4, $curve['bars']);
        $this->assertSame([1, 10], array_column($curve['scale'], 'value'));
        foreach ($curve['bars'] as $bar) {
            $this->assertTrue($bar['x'] > $curve['left'] && $bar['x'] < $curve['right']);
            $this->assertTrue($bar['distinct'] >= $bar['known'] && $bar['distinct'] <= $curve['bottom']);
        }
        // Doubling every generation climbs by the same step on a logarithmic scale
        $points = array_map(static fn (string $point): float => (float) explode(',', $point)[1], explode(' ', $curve['possible']));
        $this->assertEqualsWithDelta($points[0] - $points[1], $points[2] - $points[3], 0.2);
        $this->assertSame($curve['bottom'], $curve['dots'][0]['y']);
        $this->assertSame(50.0, round(100 * ($curve['bottom'] - $curve['dots'][3]['y']) / ($curve['bottom'] - $curve['top'])));
    }

    // The preview: the plot over the whole picture, no generation named
    public function testThePreviewHoldsNoWords(): void
    {
        $curve = ImplexCurve::of(self::generations(), 400, 400, false);

        $this->assertFalse($curve['labels']);
        $this->assertSame([], array_filter(array_column($curve['bars'], 'label')));
        $this->assertSame(396.0, $curve['right']);
    }

    // Generations too narrow to name each: one in two named, the odd ones
    public function testNarrowGenerationsNamedOneInTwo(): void
    {
        $generations = array_map(static fn (int $generation): array => ['generation' => $generation, 'possible' => 1 << ($generation - 1), 'known' => 1, 'distinct' => 1, 'implex' => 0.0], range(1, 30));

        $named = array_column(array_filter(ImplexCurve::of($generations, 600, 300)['bars'], static fn (array $bar): bool => $bar['label']), 'generation');

        $this->assertSame(range(1, 29, 2), $named);
    }

    /** @return list<array{generation: int, possible: int, known: int, distinct: int, implex: float}> */
    private static function generations(): array
    {
        return [
            ['generation' => 1, 'possible' => 1, 'known' => 1, 'distinct' => 1, 'implex' => 0.0],
            ['generation' => 2, 'possible' => 2, 'known' => 2, 'distinct' => 2, 'implex' => 0.0],
            ['generation' => 3, 'possible' => 4, 'known' => 4, 'distinct' => 3, 'implex' => 25.0],
            ['generation' => 4, 'possible' => 8, 'known' => 6, 'distinct' => 3, 'implex' => 50.0],
        ];
    }
}
