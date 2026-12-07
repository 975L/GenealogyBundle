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
use c975L\GenealogyBundle\Chart\PdfCanvas;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The drawing of a union of relatives on one page, wide enough for its longest record, one naming a parent of a long name
#[RequiresPhpExtension('pdo_sqlite')]
class ImplexPdfTest extends TestCase
{
    use KinshipTreeTrait;

    public function testTheLongestRecordIsNeverCut(): void
    {
        $entityManager = $this->kinshipTree();
        $tree = FamilyTree::load($entityManager, true);
        $tree->get('I16')?->setName(str_repeat('Item-sixteen ', 20), 'Sixteen');
        $implex = Implexes::find($tree, 'F8') ?? throw new \LogicException('No union found.');
        $suffix = ' — ' . TestTwig::translator()->trans('chart.implex_no_record', [], 'genealogy');
        $longest = max(array_map(static fn (array $proof): float => PdfCanvas::textWidth($proof['text'] . (null !== $proof['date'] ? ', ' . $proof['date'] : '') . (null === $proof['url'] ? $suffix : ''), 2.6, false), TestTwig::implexDrawing($entityManager)->proofs($implex['family'], $implex['kinship'])));

        $pdf = TestTwig::implexPdf($entityManager)->poster($implex['family'], $implex['kinship']);

        $this->assertSame(1, preg_match('/\/BBox \[(\S+) \S+ (\S+) \S+\]/', $pdf, $box));
        $this->assertGreaterThanOrEqual(2.6 + $longest, (float) $box[2] - (float) $box[1] - 2 * 12.0);
    }
}
