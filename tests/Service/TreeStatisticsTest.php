<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeStatistics;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The figures of the tree: its size, the lives, the marriages and the children by century, the names most borne and the longest lives; an empty tree gives no figure to divide by nothing, and the figures are worked out once per import
#[RequiresPhpExtension('pdo_sqlite')]
class TreeStatisticsTest extends TestCase
{
    // A small tree: a life ending « before 1961 », three short lives, a union of one child and one of three
    private const string TREE = <<<'GEDCOM'
        0 HEAD
        0 @I1@ INDI
        1 NAME Arthur /DOE/
        1 BIRT
        2 DATE 13 APR 1853
        1 DEAT
        2 DATE BEF 1961
        0 @I2@ INDI
        1 NAME Anne /DOE/
        1 BIRT
        2 DATE 10 DEC 1850
        2 PLAC Town-A
        3 MAP
        4 LATI N48.0
        4 LONG E2.0
        1 DEAT
        2 DATE 5 JAN 1851
        2 PLAC Town-A
        3 MAP
        4 LATI N48.0
        4 LONG E2.0
        1 FAMC @F2@
        0 @I3@ INDI
        1 NAME Paul /DOE/
        1 BIRT
        2 DATE 1852
        2 PLAC Town-A
        3 MAP
        4 LATI N48.0
        4 LONG E2.0
        1 DEAT
        2 DATE 1855
        2 PLAC Town-B
        3 MAP
        4 LATI N49.0
        4 LONG E2.0
        1 OCCU farmer
        1 OCCU Farmer
        1 FAMC @F2@
        0 @I4@ INDI
        1 NAME Louis /DOE/
        1 BIRT
        2 DATE ABT 1854
        1 DEAT
        2 DATE 3 MAR 1920
        2 PLAC Town-B
        3 MAP
        4 LATI N49.0
        4 LONG E2.0
        1 BAPM
        2 PLAC Town-A
        3 MAP
        4 LATI N48.0
        4 LONG E2.0
        1 OCCU Farmer
        1 FAMC @F2@
        0 @F1@ FAM
        1 HUSB @I1@
        1 CHIL @I4@
        1 MARR
        2 DATE 1849
        0 @F2@ FAM
        1 MARR
        2 DATE 5 MAY 1849
        0 TRLR
        GEDCOM;

    public function testTheFiguresOfTheTree(): void
    {
        $statistics = self::statistics(TestEntityManager::withDemoTree());

        $this->assertSame([15, 6, 7, 1895, 2011], [$statistics['people'], $statistics['unions'], $statistics['surnames'], $statistics['firstYear'], $statistics['lastYear']]);
        $this->assertSame([['century' => 1800, 'average' => 76.0, 'count' => 2], ['century' => 1900, 'average' => 81.6, 'count' => 5]], $statistics['longevity']);
        $this->assertSame(['century' => 2000, 'men' => 26.0, 'women' => 24.0, 'count' => 2], $statistics['marriage'][1]);
        $this->assertSame(['century' => 2000, 'average' => 2.0, 'count' => 1], $statistics['children'][1]);
        $this->assertSame(['name' => 'MARTIN', 'count' => 7], $statistics['surnameRanks'][0]);
        $this->assertCount(8, $statistics['firstNames']['women']);
        $this->assertSame(['xref' => 'I9', 'name' => 'Marie ROUX', 'age' => 85], $statistics['longestLives'][0]);
        $this->assertCount(TreeStatistics::LONGEST, $statistics['longestLives']);
    }

    // A date bounded on one side gives no age and a union of one child is left out
    public function testTheLivesOfASmallTree(): void
    {
        $statistics = self::statistics(TestEntityManager::withTree(self::TREE));

        $this->assertSame([['century' => 1800, 'average' => (1 + 3 + 66) / 3, 'count' => 3]], $statistics['longevity']);
        $this->assertNotContains('I1', array_column($statistics['longestLives'], 'xref'));
        $this->assertSame([['century' => 1800, 'average' => 3.0, 'count' => 1]], $statistics['children']);
    }

    public function testAnEmptyTree(): void
    {
        $statistics = self::statistics(TestEntityManager::create());

        $this->assertSame([0, null, [], [], [], []], [$statistics['people'], $statistics['firstYear'], $statistics['longevity'], $statistics['marriage'], $statistics['children'], $statistics['longestLives']]);
    }

    // The figures kept until the next import, then worked out again
    public function testTheFiguresAreKeptUntilTheNextImport(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $statistics = new TreeStatistics($entityManager, $cache);
        $this->assertSame(15, $statistics->compute()['people']);

        $entityManager->remove(TestEntityManager::person($entityManager, 'I4'));
        $entityManager->flush();
        $this->assertSame(15, $statistics->compute()['people']);

        new TreeCacheInvalidator($cache)->invalidate();
        $this->assertSame(14, $statistics->compute()['people']);
    }

    // Two trees in two databases keep their figures apart in a shared cache
    public function testTheFiguresAreKeptByDatabase(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $other = TestEntityManager::withDemoTree();
        $other->remove(TestEntityManager::person($other, 'I4'));
        $other->flush();
        $connection = $this->createStub(Connection::class);
        $connection->method('getParams')->willReturn(['dbname' => 'tree-2']);
        $otherTree = new class ($other, $connection) extends EntityManagerDecorator {
            public function __construct(EntityManagerInterface $wrapped, private readonly Connection $connection)
            {
                parent::__construct($wrapped);
            }

            // The connection of another database
            public function getConnection(): Connection
            {
                return $this->connection;
            }
        };

        $this->assertSame(15, new TreeStatistics(TestEntityManager::withDemoTree(), $cache)->compute()['people']);
        $this->assertSame(14, new TreeStatistics($otherTree, $cache)->compute()['people']);
    }

    // The people of the longest lives read back from their ids, an id no longer in the tree left out
    public function testThePeopleOfTheLongestLives(): void
    {
        $statistics = new TreeStatistics(TestEntityManager::withDemoTree(), new TagAwareAdapter(new ArrayAdapter()));
        $people = $statistics->people([['xref' => 'I9', 'name' => 'Marie ROUX', 'age' => 85], ['xref' => 'I999', 'name' => 'Nobody', 'age' => 90]]);

        $this->assertCount(1, $people);
        $this->assertSame(['I9', 85], [$people[0]['person']->getXref(), $people[0]['age']]);
    }

    // The figures of a tree, worked out with a cache of their own
    /** @return array<string, mixed> */
    private static function statistics(EntityManagerInterface $entityManager): array
    {
        return new TreeStatistics($entityManager, new TagAwareAdapter(new ArrayAdapter()))->compute();
    }
}
