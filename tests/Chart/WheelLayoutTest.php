<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Chart\WheelLayout;
use c975L\GenealogyBundle\Enum\Sex;
use PHPUnit\Framework\TestCase;

class WheelLayoutTest extends TestCase
{
    // The tree's wheel, its Sosa numbers written by a stand-in for the translated label
    private static function layout(int $paternalLine = 6): WheelLayout
    {
        return WheelLayout::of(AncestorTree::of(ChartFixture::tree($paternalLine)), static fn (int $number): string => 'item-' . $number);
    }

    /** @return array<int, \c975L\GenealogyBundle\Chart\WheelCell> */
    private function cells(int $paternalLine = 6): array
    {
        $cells = [];
        foreach (self::layout($paternalLine)->cells as $cell) {
            $cells[$cell->number] = $cell;
        }

        return $cells;
    }

    // Father and mother share their child's angle with no gap nor overlap, the parents covering the whole turn
    public function testParentsShareTheirChildsAngle(): void
    {
        $cells = $this->cells();

        $this->assertEqualsWithDelta(2 * M_PI, $cells[3]->toAngle - $cells[2]->fromAngle, 1e-9);
        $this->assertEqualsWithDelta($cells[2]->toAngle, $cells[3]->fromAngle, 1e-9);
        $this->assertEqualsWithDelta($cells[4]->fromAngle, $cells[2]->fromAngle, 1e-9);
        $this->assertEqualsWithDelta($cells[5]->toAngle, $cells[2]->toAngle, 1e-9);
    }

    // The branch with more known ancestors is wider, the farther ones counting less so that the thin branch keeps room
    public function testKnownBranchesWidenTheirAncestor(): void
    {
        $cells = $this->cells(12);
        $father = $cells[2]->toAngle - $cells[2]->fromAngle;
        $mother = $cells[3]->toAngle - $cells[3]->fromAngle;

        $this->assertGreaterThan($mother, $father);
        $this->assertLessThan(5 * $mother, $father);
    }

    // No text under the readable size, and every ancestor named
    public function testTextsStayReadable(): void
    {
        foreach ($this->cells() as $cell) {
            $this->assertNotEmpty($cell->texts);
            foreach ($cell->texts as $text) {
                $this->assertGreaterThanOrEqual(WheelLayout::MIN_FONT * 0.85 * 0.7, $text->size);
            }
        }
        $this->assertSame('SURNAME-root', $this->cells()[1]->texts[0]->text);

        // The Sosa number goes through the label given, the wheel writing no word of its own
        $this->assertContains('item-1', array_map(static fn ($text): string => $text->text, $this->cells()[1]->texts));
        $this->assertContains('item-5', array_map(static fn ($text): string => $text->text, $this->cells()[5]->texts));
    }

    // Each grandparent's branch has its own hue, the person and the parents stay grey
    public function testColorsFollowTheGrandparents(): void
    {
        $this->assertSame(WheelLayout::color(2, Sex::Male), WheelLayout::color(3, Sex::Female));
        $this->assertNotSame(WheelLayout::color(4, Sex::Male), WheelLayout::color(5, Sex::Male));
        $this->assertNotSame(WheelLayout::color(8, Sex::Male), WheelLayout::color(9, Sex::Female));
        $this->assertEqualsWithDelta([1.0, 0.0, 0.0], WheelLayout::hsl(0, 1, 0.5), 1e-9);
    }

    // The box reaches the farthest ring, and three borders run along each branch of the parents, grandparents and great-grandparents (two, four and one here)
    public function testExtentAndBorders(): void
    {
        $layout = self::layout();
        $farthest = max(array_map(static fn ($cell): float => $cell->outerRadius, $layout->cells));

        $this->assertEqualsWithDelta($farthest, max(array_map(abs(...), $layout->extent)), 1.0);
        $this->assertCount(3 * 7, $layout->borders);
    }
}
