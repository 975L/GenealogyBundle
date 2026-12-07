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
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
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

    public function testAWheelIsKeptUntilTheNextImport(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::translator(), $this->folder);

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
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::translator(), $this->folder);

        foreach (['ascendants', 'ascendants-a4', 'descendants', 'sablier-a4'] as $kind) {
            $this->assertStringStartsWith('%PDF', (string) file_get_contents((string) $store->get($kind, 'I1')));
            $this->assertCount(1, glob($this->folder . '/' . $kind . '-I1-*.pdf') ?: []);
        }
    }

    public function testNoWheelForSomeoneUnknownOrAnotherKind(): void
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::translator(), $this->folder);

        $this->assertNull($store->get(ChartStore::WHEEL, 'I999'));
        $this->assertNull($store->get('livre', 'I1'));
        $this->assertDirectoryDoesNotExist($this->folder);
    }

    // A chart handed over under its kind and the id of the person, its A4 sheets with the mark after the id
    // The drawing of a union of relatives kept by the union's id, none for a union of strangers or unknown
    public function testTheDrawingOfAUnionOfRelatives(): void
    {
        $store = new ChartStore($this->kinshipTree(), TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::translator(), $this->folder);

        $chart = (string) $store->implex('F8');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($chart));
        $this->assertSame($chart, $store->implex('F8'));
        $this->assertCount(1, glob($this->folder . '/implexe-F8-*.pdf') ?: []);
        $this->assertStringContainsString('/genealogy_person/I1', (string) file_get_contents($chart));
        $this->assertNull($store->implex('F5'));
        $this->assertNull($store->implex('F999'));
    }

    // A chart drawn in each language apart, named after it, a drawing in one never removing the other
    public function testAChartIsKeptPerLanguage(): void
    {
        $translator = TestTwig::translator();
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), $translator, $this->folder);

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
