<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\TreeStatistics;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The figures of the tree: its size, the lives, the marriages and the children by century, the names most borne and the longest lives; an empty tree gives no figure to divide by nothing
#[RequiresPhpExtension('pdo_sqlite')]
class TreeStatisticsTest extends TestCase
{
    public function testTheFiguresOfTheTree(): void
    {
        $statistics = new TreeStatistics(TestEntityManager::withDemoTree())->compute();

        $this->assertSame([15, 6, 7, 1895, 2011], [$statistics['people'], $statistics['unions'], $statistics['surnames'], $statistics['firstYear'], $statistics['lastYear']]);
        $this->assertSame([['century' => 1800, 'average' => 73.0, 'count' => 3], ['century' => 1900, 'average' => 81.6, 'count' => 5]], $statistics['longevity']);
        $this->assertSame(['century' => 2000, 'men' => 26.0, 'women' => 24.0, 'count' => 2], $statistics['marriage'][1]);
        $this->assertSame(['century' => 2000, 'average' => 2.0, 'count' => 1], $statistics['children'][1]);
        $this->assertSame(['name' => 'MARTIN', 'count' => 7], $statistics['surnameRanks'][0]);
        $this->assertCount(8, $statistics['firstNames']['women']);
        $this->assertSame(['I9', 85], [$statistics['longestLives'][0]['person']->getXref(), $statistics['longestLives'][0]['age']]);
        $this->assertCount(TreeStatistics::LONGEST, $statistics['longestLives']);
    }

    public function testAnEmptyTree(): void
    {
        $statistics = new TreeStatistics(TestEntityManager::create())->compute();

        $this->assertSame([0, null, [], [], [], []], [$statistics['people'], $statistics['firstYear'], $statistics['longevity'], $statistics['marriage'], $statistics['children'], $statistics['longestLives']]);
    }
}
