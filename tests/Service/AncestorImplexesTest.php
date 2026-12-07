<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// How far the ancestors fold onto themselves: the child of half siblings reaches their common mother twice, by two Sosa numbers of the same generation
#[RequiresPhpExtension('pdo_sqlite')]
class AncestorImplexesTest extends TestCase
{
    use KinshipTreeTrait;

    public function testTheChildOfHalfSiblingsHoldsOneAncestorTwice(): void
    {
        $implexes = new AncestorImplexes($this->kinshipTree('full-cousins.ged'))->of('I8') ?? throw new \LogicException('Nobody found.');

        $this->assertSame('I8', $implexes['person']->getXref());
        $this->assertSame([1, 2, 3], array_column($implexes['generations'], 'generation'));
        $this->assertSame([1, 2, 4], array_column($implexes['generations'], 'possible'));
        $this->assertSame([1, 2, 4], array_column($implexes['generations'], 'known'));
        $this->assertSame([1, 2, 3], array_column($implexes['generations'], 'distinct'));
        $this->assertSame([0.0, 0.0, 25.0], array_column($implexes['generations'], 'implex'));
        $this->assertSame([100.0, 100.0, 100.0], array_column($implexes['generations'], 'completeness'));
        $this->assertSame(7, $implexes['known']);
        $this->assertSame(6, $implexes['distinct']);
        $this->assertSame(14.3, $implexes['implex']);
        $this->assertCount(1, $implexes['repeats']);
        $this->assertSame('I2', $implexes['repeats'][0]['person']->getXref());
        $this->assertSame([5, 7], $implexes['repeats'][0]['numbers']);
        $this->assertSame(3, $implexes['repeats'][0]['generation']);
    }

    // A tree with no implex: every number its own person, the generations half filled counted as such, with their years of birth
    public function testATreeWithoutImplex(): void
    {
        $implexes = new AncestorImplexes(TestEntityManager::withDemoTree())->of('I1') ?? throw new \LogicException('Nobody found.');

        $this->assertSame([], $implexes['repeats']);
        $this->assertSame(0.0, $implexes['implex']);
        $this->assertSame($implexes['known'], $implexes['distinct']);
        $this->assertNotNull($implexes['generations'][1]['from']);
        $this->assertLessThanOrEqual($implexes['generations'][1]['to'], $implexes['generations'][1]['from']);
    }

    public function testAPersonWithoutAncestorsIsTheirOnlyGeneration(): void
    {
        $implexes = new AncestorImplexes(TestEntityManager::withDemoTree())->of('I2') ?? throw new \LogicException('Nobody found.');

        $this->assertCount(1, $implexes['generations']);
        $this->assertSame(1, $implexes['known']);
    }

    public function testNobodyForAnUnknownId(): void
    {
        $this->assertNull(new AncestorImplexes(TestEntityManager::withDemoTree())->of('I999'));
    }
}
