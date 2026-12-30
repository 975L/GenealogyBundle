<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Chart\SheetGrid;
use c975L\GenealogyBundle\Chart\WheelPrint;
use c975L\GenealogyBundle\Chart\WheelPrintProviderInterface;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use c975L\GenealogyBundle\Tests\Fixtures\TestChartProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use c975L\GenealogyBundle\Tests\Fixtures\TestPrintStyle;
use c975L\GenealogyBundle\Tests\Fixtures\TestQrCode;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Filesystem\Filesystem;

// A wheel is drawn once and kept, drawn again under another name after an import, the previous one removed, and none for someone the tree does not hold
#[RequiresPhpExtension('pdo_sqlite')]
class ChartStoreTest extends BookTestCase
{
    use KinshipTreeTrait;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-wheels-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // The sheets of the wheel follow the print the application gives for the person, asked in the language read
    public function testTheSheetsOfTheWheelFollowThePrintKept(): void
    {
        $prints = $this->createMock(WheelPrintProviderInterface::class);
        $prints->expects($this->once())->method('find')->with($this->uid('I1'), TestTwig::translator()->getLocale())->willReturn(null);
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), wheelPrints: $prints);

        $store->get(ChartStore::WHEEL, $this->uid('I1'));
        $this->assertStringStartsWith('%PDF', (string) file_get_contents((string) $store->get(ChartStore::WHEEL_SHEETS, $this->uid('I1'))));
    }

    // The sheets kept are drawn again once the application gives another print or none, still kept by a purge, the former file removed
    public function testTheSheetsOfTheWheelAreDrawnAgainWhenThePrintChanges(): void
    {
        $grid = static fn (float $left): WheelPrint => new WheelPrint([], [-200, -200, 200, 200], new SheetGrid(210, 297, 180, 260, $left, -200, [0, 1, 2], [0, 1]), []);
        $prints = $this->createStub(WheelPrintProviderInterface::class);
        $prints->method('find')->willReturnOnConsecutiveCalls($grid(-200), $grid(-200), $grid(-200), $grid(-210), null);
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder, 'thumbnails' => $this->folder . '/thumbnails']), wheelPrints: $prints);

        $first = (string) $store->get(ChartStore::WHEEL_SHEETS, $this->uid('I1'));
        $store->purge();
        $this->assertFileExists($first);
        $this->assertSame($first, $store->get(ChartStore::WHEEL_SHEETS, $this->uid('I1')));
        $this->assertSame([ChartStore::WHEEL_SHEETS], array_keys($store->drawn($this->uid('I1'))));

        $second = (string) $store->get(ChartStore::WHEEL_SHEETS, $this->uid('I1'));
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($first);
        $this->assertStringEndsWith('-' . $store->fingerprint() . '.pdf', (string) $store->get(ChartStore::WHEEL_SHEETS, $this->uid('I1')));
        $this->assertFileDoesNotExist($second);
    }

    public function testAWheelIsKeptUntilTheNextImport(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        $first = (string) $store->get(ChartStore::WHEEL, $this->uid('I1'));
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($first));
        touch($first, 1000);
        $this->assertSame($first, $store->get(ChartStore::WHEEL, $this->uid('I1')));
        clearstatcache();
        $this->assertSame(1000, filemtime($first));

        $this->entityManager->persist(new ImportLog('item-1', []));
        $this->entityManager->flush();
        $second = (string) $store->get(ChartStore::WHEEL, $this->uid('I1'));

        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($first);
        $this->assertCount(1, glob($this->folder . '/wheel/' . $this->uid('I1') . '-*.pdf') ?: []);
    }

    // A style of the application draws the charts again, one without a name leaves those already drawn
    public function testAChartIsDrawnAgainInAnotherStyle(): void
    {
        $store = fn (?TestPrintStyle $style): ChartStore => new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), printStyle: $style);
        $uid = $this->uid('I1');
        $first = (string) $store(null)->get(ChartStore::WHEEL, $uid);

        $this->assertSame($first, $store(new TestPrintStyle(''))->get(ChartStore::WHEEL, $uid));
        $styled = (string) $store(new TestPrintStyle('item-1'))->get(ChartStore::WHEEL, $uid);
        $this->assertNotSame($first, $styled);
        $this->assertFileDoesNotExist($first);
        $this->assertNotSame($styled, $store(new TestPrintStyle('item-2'))->get(ChartStore::WHEEL, $uid));
    }

    // An application changing its QR code has the charts drawn again, one naming none keeping those of the bundle
    public function testAnotherQrCodeDrawsTheChartsAgain(): void
    {
        $store = fn (?TestQrCode $qrCode): ChartStore => new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), personQrCode: $qrCode);
        $first = $store(null)->fingerprint();

        $this->assertSame($first, $store(new TestQrCode())->fingerprint());
        $named = $store(new TestQrCode('item-1'))->fingerprint();
        $this->assertNotSame($first, $named);
        $this->assertNotSame($named, $store(new TestQrCode('item-2'))->fingerprint());
    }

    // Each tree kept apart, as one poster and as A4 sheets
    public function testTheTreesAreKept(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        foreach (['ascendants' => 'ancestors', 'ascendants-a4' => 'ancestors-a4', 'descendants' => 'descendants', 'sablier-a4' => 'hourglass-a4'] as $kind => $folder) {
            $this->assertStringStartsWith('%PDF', (string) file_get_contents((string) $store->get($kind, $this->uid('I1'))));
            $this->assertCount(1, glob($this->folder . '/' . $folder . '/' . $this->uid('I1') . '-*.pdf') ?: []);
        }
    }

    // The purge keeps the drawings of the last import and removes the older ones, the folder of the book no application claims, while each provider purges its own
    public function testThePurgeKeepsOnlyTheLastImport(): void
    {
        $provider = new TestChartProvider($this->folder);
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), [$provider]);
        $current = (string) $store->get(ChartStore::WHEEL, $this->uid('I1'));
        $stale = $this->folder . '/wheel/' . $this->uid('I1') . '-fr-0123456789abcdef.pdf';
        touch($stale);
        new Filesystem()->dumpFile($this->folder . '/book/' . $this->uid('I1') . '-0123456789abcdef.pdf', '%PDF');

        $store->purge();

        $this->assertFileExists($current);
        $this->assertFileDoesNotExist($stale);
        $this->assertDirectoryDoesNotExist($this->folder . '/book');
        $this->assertSame(1, $provider->purges);
    }

    // The folder of the book claimed by a chart of the application is left to its provider
    public function testAClaimedFolderIsKept(): void
    {
        $provider = new class ($this->folder) extends TestChartProvider {
            public function charts(): array
            {
                return [new PersonChart('livre', 'book', 'book', 'item_route', 'label.item_1')];
            }
        };
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), [$provider]);
        new Filesystem()->dumpFile($this->folder . '/book/item-1.pdf', '%PDF');

        $store->purge();

        $this->assertFileExists($this->folder . '/book/item-1.pdf');
        $this->assertSame(['book'], $store->folders());
    }

    // A chart of the application drawn by its provider, listed among the drawn ones once it is, its preview handed over, none for a kind of the bundle
    public function testAChartOfTheApplication(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), [new TestChartProvider($this->folder)]);

        $this->assertSame(['item-1', 'item-2'], array_map(static fn (PersonChart $chart): string => $chart->kind, $store->added()));
        $this->assertSame('item', $store->chart('item-1')?->folder);
        $this->assertNull($store->chart(ChartStore::WHEEL));
        $this->assertNull($store->ready('item-1', $this->uid('I1')));
        $this->assertArrayNotHasKey('item-1', $store->drawn($this->uid('I1')));

        $path = (string) $store->get('item-1', $this->uid('I1'));

        $this->assertSame($path, $store->ready('item-1', $this->uid('I1')));
        $this->assertArrayHasKey('item-1', $store->drawn($this->uid('I1')));
        $this->assertNull($store->ready(ChartStore::WHEEL, $this->uid('I1')));
    }

    public function testNoWheelForSomeoneUnknownOrAnotherKind(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        $this->assertNull($store->get(ChartStore::WHEEL, 'I999'));
        $this->assertNull($store->get('livre', $this->uid('I1')));
        $this->assertDirectoryDoesNotExist($this->folder);
    }

    // Chart filed by kind and person id, A4 sheets marked after it, a relatives' union drawing by union id, none for strangers
    public function testTheDrawingOfAUnionOfRelatives(): void
    {
        $tree = $this->kinshipTree();
        $store = new ChartStore($tree, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($tree), TestTwig::coverSheet($tree), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        $chart = (string) $store->implex('F8');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($chart));
        $this->assertSame($chart, $store->implex('F8'));
        $this->assertCount(1, glob($this->folder . '/implex/F8-*.pdf') ?: []);
        $this->assertStringContainsString('/genealogy_person/' . TestEntityManager::uidOf($tree, 'I1'), PdfText::of((string) file_get_contents($chart)));
        $this->assertNull($store->implex('F5'));
        $this->assertNull($store->implex('F999'));
    }

    // An id of the file climbing out of the folder names a file inside it all the same
    public function testTheIdOfAUnionNeverLeavesTheFolder(): void
    {
        $tree = $this->kinshipTree();
        $tree->getConnection()->executeStatement("UPDATE genealogy_family SET xref = '../../F8' WHERE xref = 'F8'");
        $tree->clear();
        $store = new ChartStore($tree, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($tree), TestTwig::coverSheet($tree), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        $this->assertSame($this->folder . '/implex', \dirname((string) $store->implex('../../F8')));
    }

    // The implexes of the ancestors kept as the other charts, none for someone without a parent
    public function testTheImplexesOfTheAncestorsAreKept(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));

        $chart = (string) $store->get(ChartStore::IMPLEXES, $this->uid('I1'));
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($chart));
        $this->assertSame($chart, $store->get(ChartStore::IMPLEXES, $this->uid('I1')));
        $this->assertCount(1, glob($this->folder . '/implexes/' . $this->uid('I1') . '-*.pdf') ?: []);
        $this->assertNull($store->get(ChartStore::IMPLEXES, $this->uid('I12')));
    }

    // What is already drawn and when, none drawn here: the charts of the last import
    public function testWhatIsAlreadyDrawn(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));
        $this->assertSame([], $store->drawn($this->uid('I1')));

        touch((string) $store->get(ChartStore::WHEEL, $this->uid('I1')), 1000);
        clearstatcache();
        $drawn = $store->drawn($this->uid('I1'));

        $this->assertSame([ChartStore::WHEEL], array_keys($drawn));
        $this->assertSame(1000, $drawn[ChartStore::WHEEL]->getTimestamp());

        // The fingerprint a caller already holds names the charts looked for
        $this->assertEquals($drawn, $store->drawn($this->uid('I1'), $store->fingerprint()));
        $this->assertSame([], $store->drawn($this->uid('I1'), '0123456789abcdef'));
    }

    // A chart drawn in each language apart, named after it, a drawing in one never removing the other
    public function testAChartIsKeptPerLanguage(): void
    {
        $translator = TestTwig::translator();
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), $translator, new TestFolders(['prints' => $this->folder]));

        $french = (string) $store->get(ChartStore::WHEEL, $this->uid('I1'));
        $translator->setLocale('en');
        $english = (string) $store->get(ChartStore::WHEEL, $this->uid('I1'));

        $this->assertStringStartsWith($this->folder . '/wheel/' . $this->uid('I1') . '-fr-', $french);
        $this->assertStringStartsWith($this->folder . '/wheel/' . $this->uid('I1') . '-en-', $english);
        $this->assertFileExists($french);
    }
}
