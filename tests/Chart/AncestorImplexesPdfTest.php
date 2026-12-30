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
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The implexes of the ancestors as a PDF: the curve inlined, its legend, the generations counted and the couples of relatives, each name leading to their sheet on the site
#[RequiresPhpExtension('pdo_sqlite')]
class AncestorImplexesPdfTest extends TestCase
{
    use KinshipTreeTrait;

    public function testTheImplexesOfTheAncestors(): void
    {
        $tree = $this->kinshipTree('full-cousins.ged');
        $person = FamilyTree::load($tree, true)->get('I8') ?? throw new \LogicException('Nobody found.');
        $html = TestTwig::ancestorImplexesPdf($tree)->html($person);

        $this->assertStringContainsString('<img class="implexes-curve" src="data:image/svg+xml;base64,', $html);
        preg_match('/data:image\/svg\+xml;base64,([^"]+)"/', $html, $curve);
        $this->assertNotFalse(simplexml_load_string(base64_decode($curve[1] ?? '', true) ?: ''));
        $this->assertStringContainsString('implexes-legend--rate', $html);
        $this->assertStringContainsString('<div class="implexes-code"><img src="' . TestTwig::personQrCode()->dataUri(TestTwig::personUrls()->url($person)) . '" alt="">I8</div>', $html);
        $this->assertStringContainsString('6 ancêtres différents pour 7 places connues dans l&#039;arbre, soit 14,3 % d&#039;implexe.', $html);
        $this->assertStringContainsString('<td>25,0 %</td>', $html);
        $this->assertMatchesRegularExpression('/<img class="implexes-curve".*Ce qui a été trouvé.*<table>.*Le couple apparenté \(1\).*<table class="implexes-lines"/s', $html);
        $this->assertStringContainsString('Cet ancêtre commun est le seul présent plusieurs fois', $html);
        $this->assertStringContainsString('<a href="https://example.test/genealogy_person/' . TestEntityManager::uidOf($tree, 'I2') . '">Item TWO</a>', $html);
        $this->assertStringContainsString('<a href="https://example.test/genealogy_person/' . TestEntityManager::uidOf($tree, 'I6') . '">Item SIX</a>', $html);
        $this->assertStringStartsWith('%PDF', TestTwig::ancestorImplexesPdf($tree)->pdf($person));
        $this->assertStringContainsString('-' . $person->getXref() . '.pdf · page {page} / {pages} · généré le 31/01/2026 14:05 UTC par {logo} c975L/GenealogyBundle', TestTwig::ancestorImplexesPdf($tree)->pdf($person));
    }

    public function testNoAncestorHoldingSeveralNumbers(): void
    {
        $tree = TestEntityManager::withDemoTree();
        $person = FamilyTree::load($tree, true)->get('I1') ?? throw new \LogicException('Nobody found.');

        $html = TestTwig::ancestorImplexesPdf($tree)->html($person);
        $this->assertStringContainsString('Aucun couple d&#039;ancêtres n&#039;était déjà apparenté.', $html);
        $this->assertStringNotContainsString('apparenté (0)', $html);
    }

    // A couple related twice told with both its ties, each going down to the couple by its own lines
    public function testACoupleRelatedByTwoBranches(): void
    {
        $tree = $this->kinshipTree('double-cousins.ged');
        $html = TestTwig::ancestorImplexesPdf($tree)->html(FamilyTree::load($tree, true)->get('I1') ?? throw new \LogicException('Nobody found.'));

        $this->assertStringContainsString('Les couples apparentés (2)', $html);
        $this->assertSame(3, substr_count($html, '<table class="implexes-lines">'));
        $this->assertSame(1, substr_count($html, 'Ils sont aussi apparentés par une autre branche'));
        $this->assertStringContainsString('genealogy_person/' . TestEntityManager::uidOf($tree, 'I16') . '"', $html);
    }
}
