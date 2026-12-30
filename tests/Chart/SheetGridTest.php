<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\SheetGrid;
use PHPUnit\Framework\TestCase;

class SheetGridTest extends TestCase
{
    // Two columns by two rows of 100 mm, from the origin
    private function grid(): SheetGrid
    {
        return new SheetGrid(120, 120, 100, 100, 0, 0, [0, 1], [0, 1]);
    }

    // A chart holding in the grid, or shrunk since, leaves it as it is
    public function testAChartHoldingInTheGridKeepsIt(): void
    {
        $this->assertEquals($this->grid(), $this->grid()->covering([0, 0, 200, 200]));
        $this->assertEquals($this->grid(), $this->grid()->covering([50, 50, 60, 60]));
    }

    // The sheets added on the right, or before the first ones, take the names following, those printed keeping theirs
    public function testTheSheetsPrintedKeepTheirNamesWhenTheGridGrows(): void
    {
        $grown = $this->grid()->covering([-10, 0, 210, 300]);

        $this->assertSame([3, 0, 1, 2], $grown->columns);
        $this->assertSame([0, 1, 2], $grown->rows);
        $this->assertSame(-100.0, $grown->left);
        $this->assertSame(0.0, $grown->top);
        $this->assertSame(12, $grown->count());
        $this->assertSame('D1', $grown->name(0, 0));
        $this->assertSame($this->grid()->name(1, 1), $grown->name(2, 1));
        $this->assertTrue($grown->isLast(3, 2));
        $this->assertFalse($grown->isLast(3, 1));
    }

    // The grid is the same once kept as JSON
    public function testTheGridIsReadBackFromJson(): void
    {
        $grid = $this->grid()->covering([-10, 0, 210, 300]);

        $this->assertEquals($grid, SheetGrid::fromArray(json_decode((string) json_encode($grid->toArray()), true)));
    }
}
