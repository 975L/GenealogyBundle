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
use c975L\GenealogyBundle\Chart\WheelSpans;
use c975L\GenealogyBundle\Entity\Person;
use PHPUnit\Framework\TestCase;

class WheelSpansTest extends TestCase
{
    // The angles of a wheel whose rings are 36 mm deep
    /**
     * @param array<int, array{float, float}> $printed
     *
     * @return array<int, array{float, float}>
     */
    private function spans(Person $root, array $printed = []): array
    {
        return WheelSpans::of(AncestorTree::of($root), array_map(static fn (int $generation): float => 36.0 * $generation, range(0, 12)), 2.3, $printed);
    }

    // Every ancestor of a person over some generations
    private function grow(Person $person, int $generations): void
    {
        if (0 === $generations) {
            return;
        }
        $father = ChartFixture::person($person->getXref() . 'f');
        $mother = ChartFixture::person($person->getXref() . 'm');
        ChartFixture::parents($person, $father, $mother);
        $this->grow($father, $generations - 1);
        $this->grow($mother, $generations - 1);
    }

    // A few ancestors more hold in the angle printed, which nothing moves
    public function testABranchHoldingInItsPrintedAngleMovesNothing(): void
    {
        $printed = $this->spans(ChartFixture::tree());
        $root = ChartFixture::tree();
        $this->grow($root->getFather()?->getMother() ?? $root, 2);

        $this->assertSame($printed, array_intersect_key($this->spans($root, $printed), $printed));
    }

    // A branch grown too large for its angle is shared again with the one beside it, the other side of the wheel staying as printed
    public function testABranchSqueezedIsSharedAgainAsNearAsItCan(): void
    {
        $printed = $this->spans(ChartFixture::tree());
        $root = ChartFixture::tree();
        $this->grow($root->getFather()?->getMother() ?? $root, 7);
        $spans = $this->spans($root, $printed);

        foreach ([2, 3, 6, 7] as $number) {
            $this->assertSame($printed[$number], $spans[$number]);
        }
        $this->assertGreaterThan($printed[5][1] - $printed[5][0], $spans[5][1] - $spans[5][0]);
        $this->assertSame($printed[2], [$spans[4][0], $spans[5][1]]);
        $this->assertSame($spans, $this->spans($root, $spans));
    }
}
