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
use c975L\GenealogyBundle\Chart\TreeLayout;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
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

        $this->assertStringContainsString('(https://catalog.example/sheet/I16)', PdfText::of(TestTwig::treePdf($entityManager, $this->personUrls())->poster(TreeLayout::ANCESTORS, $person, $tree)));
        $this->assertStringContainsString('(https://catalog.example/sheet/I16)', PdfText::of(TestTwig::wheelPdf($entityManager, $this->personUrls())->poster($person)));
    }

    // A union has no page of its own, its code leads to the first of the spouses
    public function testTheUnionLeadsToItsFirstSpouse(): void
    {
        $entityManager = $this->kinshipTree();
        $implex = Implexes::find(FamilyTree::load($entityManager, true), 'F8') ?? throw new \LogicException('No union found.');

        $this->assertStringContainsString('(https://catalog.example/sheet/' . $implex['kinship']['person']->getXref() . ')', PdfText::of(TestTwig::implexPdf($entityManager, $this->personUrls())->poster($implex['family'], $implex['kinship'])));
    }
}
