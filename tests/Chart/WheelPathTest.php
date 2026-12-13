<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\WheelBorder;
use c975L\GenealogyBundle\Chart\WheelCell;
use PHPUnit\Framework\TestCase;

// The sectors and borders of the wheel as the paths of an SVG
class WheelPathTest extends TestCase
{
    public function testASector(): void
    {
        $cell = new WheelCell(2, 10, 20, 0, M_PI / 2, [1.0, 0.5, 0.0], []);

        $this->assertSame('M20.00 0.00A20.00 20.00 0 0 1 0.00 20.00L0.00 10.00A10.00 10.00 0 0 0 10.00 0.00Z', $cell->path());
        $this->assertSame('#ff8000', $cell->color());
        // More than half the wheel takes the long way round
        $this->assertStringContainsString('A20.00 20.00 0 1 1 ', new WheelCell(2, 10, 20, 0, 1.5 * M_PI, [1.0, 1.0, 1.0], [])->path());
    }

    // The only parent known goes all around, an arc from a point to itself drawing nothing, and the centre has no hole
    public function testAFullRingAndTheCentre(): void
    {
        $ring = new WheelCell(2, 10, 20, -1.5 * M_PI, 0.5 * M_PI, [1.0, 1.0, 1.0], [])->path();

        $this->assertSame(2, substr_count($ring, 'Z'));
        $this->assertSame(4, substr_count($ring, 'A'));
        $this->assertSame(1, substr_count(new WheelCell(1, 0, 10, -1.5 * M_PI, 0.5 * M_PI, [1.0, 1.0, 1.0], [])->path(), 'Z'));
    }

    public function testABorder(): void
    {
        $this->assertSame('M10.00 0.00L20.00 0.00', new WheelBorder(10, 20, 0, 0, 1)->path());
        $this->assertSame('M10.00 0.00A10.00 10.00 0 0 1 0.00 10.00A10.00 10.00 0 0 1 -10.00 0.00', new WheelBorder(10, 10, 0, M_PI, 1)->path());
    }
}
