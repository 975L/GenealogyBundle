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
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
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

    public function testAWheelIsKeptUntilTheNextImport(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        $first = (string) $store->get(ChartStore::WHEEL, 'I1');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($first));
        touch($first, 1000);
        $this->assertSame($first, $store->get(ChartStore::WHEEL, 'I1'));
        clearstatcache();
        $this->assertSame(1000, filemtime($first));

        $this->entityManager->persist(new ImportLog('item-1', []));
        $this->entityManager->flush();
        $second = (string) $store->get(ChartStore::WHEEL, 'I1');

        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($first);
        $this->assertCount(1, glob($this->folder . '/roue-I1-*.pdf') ?: []);
    }

    // Each tree kept apart, as one poster and as A4 sheets
    public function testTheTreesAreKept(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        foreach (['ascendants', 'ascendants-a4', 'descendants', 'sablier-a4'] as $kind) {
            $this->assertStringStartsWith('%PDF', (string) file_get_contents((string) $store->get($kind, 'I1')));
            $this->assertCount(1, glob($this->folder . '/' . $kind . '-I1-*.pdf') ?: []);
        }
    }

    public function testNoWheelForSomeoneUnknownOrAnotherKind(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        $this->assertNull($store->get(ChartStore::WHEEL, 'I999'));
        $this->assertNull($store->get('livre', 'I1'));
        $this->assertDirectoryDoesNotExist($this->folder);
    }

    // A chart handed over under its kind and the id of the person, its A4 sheets with the mark after the id
    // The drawing of a union of relatives kept by the union's id, none for a union of strangers or unknown
    public function testTheDrawingOfAUnionOfRelatives(): void
    {
        $tree = $this->kinshipTree();
        $store = new ChartStore($tree, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($tree), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        $chart = (string) $store->implex('F8');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($chart));
        $this->assertSame($chart, $store->implex('F8'));
        $this->assertCount(1, glob($this->folder . '/implexe-F8-*.pdf') ?: []);
        $this->assertStringContainsString('/genealogy_person/I1', (string) file_get_contents($chart));
        $this->assertNull($store->implex('F5'));
        $this->assertNull($store->implex('F999'));
    }

    // A book cached under the folder its PDF were kept in before is read from the current one
    public function testABookCachedUnderAFormerFolderIsStillFound(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $name = '/I1-0123456789abcdef.pdf';
        $cache->get(BookStore::drawnKey('I1'), static fn (): string => '/former' . $name);
        new Filesystem()->dumpFile($this->folder . $name, '%PDF-item-1');
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), $cache, $this->folder);

        $this->assertArrayHasKey(ChartStore::BOOK, $store->drawn('I1'));
        $this->assertArrayNotHasKey(ChartStore::BOOK, $store->drawn('I2'));
    }

    // The implexes of the ancestors kept as the other charts, none for someone without a parent
    public function testTheImplexesOfTheAncestorsAreKept(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        $chart = (string) $store->get(ChartStore::IMPLEXES, 'I1');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($chart));
        $this->assertSame($chart, $store->get(ChartStore::IMPLEXES, 'I1'));
        $this->assertCount(1, glob($this->folder . '/implexes-I1-*.pdf') ?: []);
        $this->assertSame('implexes-I1.pdf', ChartStore::fileName(ChartStore::IMPLEXES, 'I1'));
        $this->assertNull($store->get(ChartStore::IMPLEXES, 'I12'));
    }

    // What is already drawn and when, none drawn here: the charts of the last import, the book as last drawn, found once then kept until BookStore draws another
    public function testWhatIsAlreadyDrawn(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::translator(), $cache, $this->folder);
        $this->assertSame([], $store->drawn('I1'));

        touch((string) $store->get(ChartStore::WHEEL, 'I1'), 1000);
        new Filesystem()->dumpFile($this->folder . '/I1-0123456789abcdef.pdf', '%PDF');
        touch($this->folder . '/I1-0123456789abcdef.pdf', 2000);
        new Filesystem()->dumpFile($this->folder . '/I10-0123456789abcdef.pdf', '%PDF');
        clearstatcache();
        $this->assertSame([ChartStore::WHEEL], array_keys($store->drawn('I1')));

        $cache->delete(BookStore::drawnKey('I1'));
        $drawn = $store->drawn('I1');

        $this->assertSame([ChartStore::WHEEL, ChartStore::BOOK], array_keys($drawn));
        $this->assertSame(1000, $drawn[ChartStore::WHEEL]->getTimestamp());
        $this->assertSame(2000, $drawn[ChartStore::BOOK]->getTimestamp());
        $this->assertCount(3, glob($this->folder . '/*.pdf') ?: []);

        // The fingerprint a caller already holds names the charts looked for
        $this->assertEquals($drawn, $store->drawn('I1', $store->fingerprint()));
        $this->assertSame([ChartStore::BOOK], array_keys($store->drawn('I1', '0123456789abcdef')));
    }

    // A chart drawn in each language apart, named after it, a drawing in one never removing the other
    public function testAChartIsKeptPerLanguage(): void
    {
        $translator = TestTwig::translator();
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), $translator, new TagAwareAdapter(new ArrayAdapter()), $this->folder);

        $french = (string) $store->get(ChartStore::WHEEL, 'I1');
        $translator->setLocale('en');
        $english = (string) $store->get(ChartStore::WHEEL, 'I1');

        $this->assertStringStartsWith($this->folder . '/roue-I1-fr-', $french);
        $this->assertStringStartsWith($this->folder . '/roue-I1-en-', $english);
        $this->assertFileExists($french);
    }

    public function testTheNameAChartIsHandedOverUnder(): void
    {
        $this->assertSame('roue-I1.pdf', ChartStore::fileName(ChartStore::WHEEL, 'I1'));
        $this->assertSame('roue-I1-a4.pdf', ChartStore::fileName(ChartStore::WHEEL_SHEETS, 'I1'));
        $this->assertSame('sablier-I1-a4.pdf', ChartStore::fileName('sablier' . ChartStore::SHEETS, 'I1'));
    }
}
