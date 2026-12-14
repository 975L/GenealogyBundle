<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Chart\ChartArchive;
use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;

// The zip of the PDF of a person, none written when there is nothing to gather
class ChartArchiveTest extends TestCase
{
    // No chart and no book: no zip, so that the caller answers 404 rather than sending a file missing
    public function testNoZipWithNothingToGather(): void
    {
        $chartCatalog = $this->createStub(ChartCatalog::class);
        $chartCatalog->method('of')->willReturn([ChartStore::WHEEL => false, 'ascendants' => null]);
        $chartStore = $this->createStub(ChartStore::class);
        $chartStore->method('get')->willReturn(null);
        $bookStore = $this->createStub(BookStore::class);
        $bookStore->method('path')->willReturn(null);
        $archive = new ChartArchive($chartCatalog, $chartStore, $bookStore, new DocumentName(TestTwig::translator()));

        $this->assertNull($archive->build(ChartFixture::person('item-1')));
    }
}
