<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\BranchPalette;
use c975L\GenealogyBundle\Enum\Sex;
use PHPUnit\Framework\TestCase;

class BranchPaletteTest extends TestCase
{
    // The person and the parents stay grey, whatever their sex
    public function testThePersonAndTheParentsAreGrey(): void
    {
        $this->assertSame(BranchPalette::ancestor(2, Sex::Male), BranchPalette::ancestor(3, Sex::Female));
        $this->assertNull(BranchPalette::hue(1));
        $this->assertNull(BranchPalette::hue(3));
    }

    // A grandparent sits between the hues of their two parents, each great-grandparent has their own hue kept by all their ancestors
    public function testEachGreatGrandparentHasTheirHue(): void
    {
        $this->assertSame(200.0, BranchPalette::hue(4));
        $this->assertSame(302.5, BranchPalette::hue(7));
        $this->assertSame(8, \count(array_unique(array_map(BranchPalette::hue(...), range(8, 15)))));
        $this->assertSame(BranchPalette::hue(13), BranchPalette::hue(13 * 32 + 31));
    }

    // Lightness does not fade outwards: a great-great-grandparent's line is only darker or lighter, men a shade apart from women
    public function testShadesSplitTheBranches(): void
    {
        $this->assertSame(BranchPalette::ancestor(16, Sex::Male), BranchPalette::ancestor(64, Sex::Male));
        $this->assertNotSame(BranchPalette::ancestor(16, Sex::Male), BranchPalette::ancestor(17, Sex::Male));
        $this->assertNotSame(BranchPalette::ancestor(8, Sex::Male), BranchPalette::ancestor(8, Sex::Female));
    }

    // Relatives and spouses are softer tints of their branch, grey outside every branch
    public function testRelativesAndSpousesAreTints(): void
    {
        $this->assertSame(BranchPalette::collateral(null), BranchPalette::spouse(null));
        $this->assertNotSame(BranchPalette::collateral(215.0), BranchPalette::spouse(215.0));
        $this->assertSame('#ff0000', BranchPalette::hex(BranchPalette::hsl(0, 1, 0.5)));
    }

    // The children take hues far apart, the eldest first and the unknown births last, a ninth child starting the hues again
    public function testEachChildHasTheirHue(): void
    {
        $hues = BranchPalette::childHues(['I3' => null, 'I2' => 1950, 'I1' => 1945, 'I4' => 1950]);

        $this->assertSame(['I1', 'I2', 'I4', 'I3'], array_keys($hues));
        $this->assertSame([215.0, 35.0, 150.0, 330.0], array_values($hues));
        $this->assertSame(215.0, array_values(BranchPalette::childHues(array_fill_keys(array_map(static fn (int $index): string => 'I' . $index, range(10, 18)), null)))[8]);
    }

    // The descendants lighter at each generation, up to a limit, men darker than women
    public function testDescendantsLightenDownTheGenerations(): void
    {
        $lightness = static fn (array $rgb): float => (max($rgb) + min($rgb)) / 2;

        $this->assertLessThan($lightness(BranchPalette::descendant(215.0, 2, Sex::Male)), $lightness(BranchPalette::descendant(215.0, 1, Sex::Male)));
        $this->assertLessThan($lightness(BranchPalette::descendant(215.0, 1, Sex::Female)), $lightness(BranchPalette::descendant(215.0, 1, Sex::Male)));
        $this->assertEqualsWithDelta(0.9, $lightness(BranchPalette::descendant(215.0, 9, Sex::Female)), 0.01);
    }
}
