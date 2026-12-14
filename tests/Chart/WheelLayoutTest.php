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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;

class WheelLayoutTest extends TestCase
{
    // The tree's wheel, each ancestor named with their id
    private static function layout(int $paternalLine = 6): WheelLayout
    {
        return WheelLayout::of(AncestorTree::of(ChartFixture::tree($paternalLine)), EventActs::translator(TestTwig::translator()));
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
        $this->assertSame('SURNAME-ROOT', $this->cells()[1]->texts[0]->text);

        // Each ancestor's id written in their cell, the wheel writing no word of its own
        $this->assertContains('root', array_map(static fn ($text): string => $text->text, $this->cells()[1]->texts));
    }

    // The dates in full where they hold at a readable size, the years alone in a sector too narrow for them beside long names
    public function testFullDatesWhereTheyHold(): void
    {
        $root = ChartFixture::person('r', Sex::Male, 1970)->setLifeDates('1970-01-31', null);
        self::grow($root, 7);
        $farthest = $root;
        for ($generation = 0; $generation < 7; ++$generation) {
            $farthest = $farthest->getFather() ?? throw new \LogicException('No father.');
        }
        $farthest->setName('Given-long-item-name-1', 'SURNAME-LONG-ITEM');
        $last = $root;
        for ($generation = 0; $generation < 7; ++$generation) {
            $last = $last->getMother() ?? throw new \LogicException('No mother.');
        }
        $last->setLifeDates('about 1900-01', 'between 1980 1985');
        $texts = [];
        foreach (WheelLayout::of(AncestorTree::of($root), EventActs::translator(TestTwig::translator()))->cells as $cell) {
            $texts[$cell->number] = implode(' | ', array_map(static fn ($text): string => $text->text, $cell->texts));
            foreach ($cell->texts as $text) {
                $this->assertGreaterThanOrEqual(WheelLayout::MIN_FONT * 0.85 * 0.7, $text->size);
            }
        }

        $this->assertStringContainsString('31/01/1970', $texts[1]);
        $this->assertStringContainsString('31/01/1900 – 02/10/1980', $texts[4]);
        $this->assertStringContainsString('31/01/1900 – 02/10/1980', $texts[16]);
        $this->assertStringContainsString('1900–1980', $texts[64]);
        $this->assertStringContainsString('1900–1980', $texts[128]);
        $this->assertStringNotContainsString('/', $texts[128]);
        $this->assertStringContainsString('v. 1900–1980/1985', $texts[255]);
    }

    // Ticks on every date leave the narrowest lines readable and inside their sector
    public function testTicksStayReadable(): void
    {
        $root = ChartFixture::person('r', Sex::Male, 1970);
        self::grow($root, 6);
        $this->walk($root, static fn (Person $person): Person => $person->setName('Given', 'SURNAME'));
        foreach (WheelLayout::of(AncestorTree::of($root), EventActs::translator(TestTwig::translator()), static fn (object $record, string $date): ?string => 'r' === $record->getXref() ? null : '/' . $date)->cells as $cell) {
            $this->assertSame(1 === $cell->number ? [] : ['/birth', '/death'], array_column($cell->ticks, 'url'));
            foreach ([...$cell->texts, ...$cell->ticks] as $drawn) {
                $this->assertGreaterThanOrEqual(WheelLayout::MIN_FONT * 0.85 * 0.7, $drawn->size);
            }
            foreach ($cell->ticks as $tick) {
                $this->assertGreaterThan($cell->innerRadius, hypot($tick->x, $tick->y));
                $this->assertLessThan($cell->outerRadius, hypot($tick->x, $tick->y));
            }
        }
    }

    // A sector too narrow for three lines writes the id after the years, never a Sosa number
    public function testNarrowSectorNamedByItsId(): void
    {
        $root = ChartFixture::person('r', Sex::Male, 1970);
        self::grow($root, 8);
        $this->walk($root, static fn (Person $person): Person => $person->setName('G', 'S')->setLifeDates(null, null));
        $texts = [];
        foreach (WheelLayout::of(AncestorTree::of($root), EventActs::translator(TestTwig::translator()))->cells as $cell) {
            foreach ($cell->texts as $text) {
                $texts[] = $text->text;
            }
        }

        $this->assertNotEmpty(array_filter($texts, static fn (string $text): bool => str_ends_with($text, '  ·  rMMMMMMMM')));
    }

    // Applies a change to a person and to every ancestor
    /** @param \Closure(Person): Person $change */
    private function walk(Person $person, \Closure $change): void
    {
        $change($person);
        foreach ([$person->getFather(), $person->getMother()] as $parent) {
            if (null !== $parent) {
                $this->walk($parent, $change);
            }
        }
    }

    // Both parents of a person, born on 31 January 1900 and dead on 2 October 1980, over so many generations
    private static function grow(Person $person, int $generations): void
    {
        if (0 === $generations) {
            return;
        }
        $parents = array_map(static fn (Sex $sex): Person => ChartFixture::person($person->getXref() . $sex->value, $sex, 1900, 1980)->setLifeDates('1900-01-31', '1980-10-02'), [Sex::Male, Sex::Female]);
        ChartFixture::parents($person, ...$parents);
        foreach ($parents as $parent) {
            self::grow($parent, $generations - 1);
        }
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
