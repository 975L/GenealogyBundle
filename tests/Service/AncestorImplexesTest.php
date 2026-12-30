<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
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
        $this->assertCount(1, $implexes['unions']);
        $this->assertSame('I8', $implexes['unions'][0]['child']->getXref());
        $this->assertSame(1, $implexes['unions'][0]['generation']);
        $this->assertSame('half_sibling', $implexes['unions'][0]['kinship']['relation']);
        $this->assertSame(['I2'], self::xrefs($implexes['unions'][0]['kinship']['ancestors']));
        $this->assertSame([], $implexes['unions'][0]['others']);
    }

    // First cousins on both sides married, reached by two of their children: the couple told once from the nearest, with its further tie, after the cousins descending from it
    public function testTheCouplesOfRelativesTheImplexesComeFrom(): void
    {
        $unions = new AncestorImplexes($this->kinshipTree('double-cousins.ged'))->of('I1')['unions'] ?? throw new \LogicException('Nobody found.');

        $this->assertSame([['I2', 'I3'], ['I6', 'I7']], array_map(static fn (array $union): array => self::xrefs([$union['kinship']['person'], $union['kinship']['other']]), $unions));
        $this->assertSame([1, 3], array_column($unions, 'generation'));
        $this->assertSame(['I1', 'I4'], self::xrefs(array_column($unions, 'child')));
        $this->assertSame(['I6', 'I7'], self::xrefs($unions[0]['kinship']['ancestors']));
        $this->assertSame([], $unions[0]['others']);
        $this->assertSame(['I12', 'I13'], self::xrefs($unions[1]['kinship']['ancestors']));
        $this->assertCount(1, $unions[1]['others']);
        $this->assertSame(['I16', 'I17'], self::xrefs($unions[1]['others'][0]['ancestors']));
        $this->assertSame(['I6', 'I9', 'I14'], self::xrefs($unions[1]['others'][0]['personLine']));
        $this->assertSame(['I7', 'I10', 'I15'], self::xrefs($unions[1]['others'][0]['otherLine']));
    }

    // Thirty-one couples a generation, each the parents of spouses of the next one: couples of relatives by the hundred, only the nearest told
    public function testTheCouplesToldAreBounded(): void
    {
        $gedcom = "0 HEAD\n";
        for ($level = 0; $level < 20; ++$level) {
            for ($couple = 0; $couple < 31; ++$couple) {
                [$family, $next] = [100 * $level + $couple, 100 * ($level + 1)];
                $gedcom .= \sprintf("0 @M%1\$d@ INDI\n1 FAMC @F%2\$d@\n0 @W%1\$d@ INDI\n1 FAMC @F%3\$d@\n0 @F%1\$d@ FAM\n1 HUSB @M%1\$d@\n1 WIFE @W%1\$d@\n", $family, $next + 2 * $couple % 31, $next + (2 * $couple + 1) % 31);
                foreach (0 === $level ? [] : range(0, 30) as $child) {
                    $gedcom .= $couple === 2 * $child % 31 ? \sprintf("1 CHIL @M%d@\n", $family - $couple - 100 + $child) : '';
                    $gedcom .= $couple === (2 * $child + 1) % 31 ? \sprintf("1 CHIL @W%d@\n", $family - $couple - 100 + $child) : '';
                }
            }
        }
        $implexes = new AncestorImplexes(TestEntityManager::withTree($gedcom . "0 TRLR\n"))->of('M0') ?? throw new \LogicException('Nobody found.');

        $this->assertCount(AncestorImplexes::MAX_UNIONS, $implexes['unions']);
    }

    // A tree with no implex: every number its own person, the generations half filled counted as such, with their years of birth
    public function testATreeWithoutImplex(): void
    {
        $implexes = new AncestorImplexes(TestEntityManager::withDemoTree())->of('I1') ?? throw new \LogicException('Nobody found.');

        $this->assertSame([], $implexes['repeats']);
        $this->assertSame([], $implexes['unions']);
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

    /**
     * @param list<Person> $people
     *
     * @return list<string>
     */
    private static function xrefs(array $people): array
    {
        return array_map(static fn (Person $person): string => $person->getXref(), $people);
    }
}
