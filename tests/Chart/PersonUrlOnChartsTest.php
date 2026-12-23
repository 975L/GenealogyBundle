<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\TreeLayout;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use c975L\GenealogyBundle\Tests\Fixtures\TestDocumentUrls;
use c975L\GenealogyBundle\Tests\Fixtures\TestPrintStyle;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// Every chart carries the address the application gives its person, never the one of the bundle's own page
#[RequiresPhpExtension('pdo_sqlite')]
class PersonUrlOnChartsTest extends TestCase
{
    use KinshipTreeTrait;

    // An application serving its sheets under addresses of its own
    private function personUrls(): PersonUrlProviderInterface
    {
        return new class implements PersonUrlProviderInterface {
            // The address of the person at the application
            public function url(Person $person): string
            {
                return 'https://catalog.example/sheet/' . $person->getXref();
            }
        };
    }

    // The person drawn is the one the code leads to
    public function testTheTreeAndTheWheelLeadToTheirPerson(): void
    {
        $entityManager = $this->kinshipTree();
        $tree = FamilyTree::load($entityManager, true);
        $person = $tree->get('I16') ?? throw new \LogicException('No person found.');

        foreach ([TestTwig::treePdf($entityManager, $this->personUrls())->poster(TreeLayout::ANCESTORS, $person, $tree), TestTwig::wheelPdf($entityManager, $this->personUrls())->poster($person)] as $pdf) {
            $this->assertStringContainsString('(https://catalog.example/sheet/I16)', PdfText::of($pdf));
            $this->assertStringContainsString('(I16) Tj', PdfText::of($pdf));
        }
    }

    // An application opening the documents itself: the code leads to the very one it is printed on, a poster apart from its A4 sheets
    public function testTheCodeLeadsToTheDocumentItself(): void
    {
        $entityManager = $this->kinshipTree();
        $tree = FamilyTree::load($entityManager, true);
        $person = $tree->get('I16') ?? throw new \LogicException('No person found.');
        $implex = Implexes::find($tree, 'F8') ?? throw new \LogicException('No union found.');
        $urls = new TestDocumentUrls();
        $treePdf = TestTwig::treePdf($entityManager, null, $urls);
        $wheelPdf = TestTwig::wheelPdf($entityManager, null, $urls);

        $documents = [
            'document/ascendants/I16' => $treePdf->poster(TreeLayout::ANCESTORS, $person, $tree),
            'document/ascendants-a4/I16' => $treePdf->sheets(TreeLayout::ANCESTORS, $person, $tree),
            'document/' . ChartStore::WHEEL . '/I16' => $wheelPdf->poster($person),
            'document/' . ChartStore::WHEEL_SHEETS . '/I16' => $wheelPdf->sheets($person),
            'union/F8/' . $implex['kinship']['person']->getXref() => TestTwig::implexPdf($entityManager, null, $urls)->poster($implex['family'], $implex['kinship']),
        ];
        foreach ($documents as $address => $pdf) {
            $this->assertStringContainsString('(https://catalog.example/' . $address . ')', PdfText::of($pdf));
        }

        $this->assertStringContainsString(TestTwig::personQrCode()->dataUri($urls->of(ChartStore::IMPLEXES, $person)), TestTwig::ancestorImplexesPdf($entityManager, $urls)->html($person));
        // The address written on a cover sheet stays the person's
        $cover = TestTwig::coverSheet($entityManager, null, null, $urls)->html($person, $tree);
        $this->assertStringContainsString(TestTwig::personQrCode()->dataUri($urls->of(ChartStore::COVER_SHEET, $person)), $cover);
        $this->assertStringContainsString('genealogy_person/' . $person->getUid(), $cover);
    }

    // The wheel, the trees and the unions are printed in the colours of the application
    public function testTheChartsTakeTheColoursOfTheApplication(): void
    {
        $entityManager = $this->kinshipTree();
        $tree = FamilyTree::load($entityManager, true);
        $person = $tree->get('I16') ?? throw new \LogicException('No person found.');
        $implex = Implexes::find($tree, 'F8') ?? throw new \LogicException('No union found.');
        $style = new TestPrintStyle('item-1');

        foreach ([null, $style] as $given) {
            foreach ([TestTwig::treePdf($entityManager, null, null, $given)->poster(TreeLayout::ANCESTORS, $person, $tree), TestTwig::wheelPdf($entityManager, null, null, $given)->poster($person), TestTwig::implexPdf($entityManager, null, null, $given)->poster($implex['family'], $implex['kinship'])] as $pdf) {
                $this->assertSame(null !== $given, str_contains(PdfText::of($pdf), '0.11 0.22 0.33 rg'));
            }
        }
    }

    // A union has no page of its own, its code leads to the first of the spouses
    public function testTheUnionLeadsToItsFirstSpouse(): void
    {
        $entityManager = $this->kinshipTree();
        $implex = Implexes::find(FamilyTree::load($entityManager, true), 'F8') ?? throw new \LogicException('No union found.');

        $xref = $implex['kinship']['person']->getXref();
        $pdf = PdfText::of(TestTwig::implexPdf($entityManager, $this->personUrls())->poster($implex['family'], $implex['kinship']));

        $this->assertStringContainsString('(https://catalog.example/sheet/' . $xref . ')', $pdf);
        $this->assertStringContainsString('(' . $xref . ') Tj', $pdf);
    }
}
