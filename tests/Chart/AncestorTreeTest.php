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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use PHPUnit\Framework\TestCase;

class AncestorTreeTest extends TestCase
{
    // 2n is the father and 2n + 1 the mother of n, a missing parent leaving its number empty
    public function testSosaNumbering(): void
    {
        $tree = AncestorTree::of(ChartFixture::tree(2));

        $this->assertSame('root', $tree->getRoot()->getXref());
        $this->assertSame('father', $tree->people[2]->getXref());
        $this->assertSame('mother', $tree->people[3]->getXref());
        $this->assertSame('mm', $tree->people[7]->getXref());
        $this->assertSame('line-2', $tree->people[16]->getXref());
        $this->assertFalse($tree->has(9));
        $this->assertSame(5, $tree->getGenerations());
    }

    // The people from an ancestor down to the root, a missing number on the way left out
    public function testTheLineDownToTheRoot(): void
    {
        $tree = AncestorTree::of(ChartFixture::tree(2));
        $xrefs = static fn (array $line): array => array_map(static fn ($person): string => $person->getXref(), $line);

        $this->assertSame(['mm', 'mother', 'root'], $xrefs($tree->line(7)));
        $this->assertSame(['root'], $xrefs($tree->line(1)));
        $this->assertSame(['mother', 'root'], $xrefs(AncestorTree::lineIn([1 => $tree->people[1], 3 => $tree->people[3]], 6)));
    }

    // An ancestor reached through two children (implex) holds both numbers
    public function testImplexKeepsBothNumbers(): void
    {
        $root = ChartFixture::person('root');
        $father = ChartFixture::person('father', Sex::Male);
        $mother = ChartFixture::person('mother', Sex::Female);
        $shared = ChartFixture::person('shared', Sex::Male);
        ChartFixture::parents($root, $father, $mother);
        ChartFixture::parents($father, $shared, null);
        ChartFixture::parents($mother, $shared, null);

        $tree = AncestorTree::of($root);

        $this->assertSame($tree->people[4], $tree->people[6]);
    }

    // A forged file marrying a brother and a sister at each generation doubles the numbers each time: they stop at the bound
    public function testMarriedSiblingsStopAtTheBound(): void
    {
        $root = ChartFixture::person('root');
        $children = [$root];
        for ($generation = 1; $generation < AncestorTree::MAX_GENERATIONS; ++$generation) {
            $father = ChartFixture::person('father-' . $generation, Sex::Male);
            $mother = ChartFixture::person('mother-' . $generation, Sex::Female);
            ChartFixture::parents($children[0], $father, $mother);
            array_map(static fn (Person $child): mixed => $child->setParentFamily($children[0]->getParentFamily()), $children);
            $children = [$father, $mother];
        }

        $this->assertLessThanOrEqual(AncestorTree::MAX_NUMBERS + 1, \count(AncestorTree::of($root)->people));
    }

    // A couple each the child of their own family loops: every person is met once on each line, and the walk ends
    public function testALoopEnds(): void
    {
        $husband = ChartFixture::person('husband', Sex::Male);
        $wife = ChartFixture::person('wife', Sex::Female);
        $root = ChartFixture::person('root');
        ChartFixture::parents($root, $husband, $wife);
        $husband->setParentFamily($root->getParentFamily());
        $wife->setParentFamily($root->getParentFamily());

        $tree = AncestorTree::of($root);

        $this->assertSame([1, 2, 3, 5, 6], array_keys($tree->people));
        $this->assertSame($wife, $tree->people[5]);
        $this->assertSame($husband, $tree->people[6]);
    }

    // A person with no known parent is a tree of one generation
    public function testAlonePerson(): void
    {
        $tree = AncestorTree::of(ChartFixture::person('alone'));

        $this->assertCount(1, $tree->people);
        $this->assertSame(1, $tree->getGenerations());
        $this->assertSame(3, AncestorTree::generation(4));
    }
}
