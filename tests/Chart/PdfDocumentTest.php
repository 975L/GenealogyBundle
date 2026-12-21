<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\PdfCanvas;
use c975L\GenealogyBundle\Chart\PdfDocument;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use PHPUnit\Framework\TestCase;

class PdfDocumentTest extends TestCase
{
    // A page wider than readers accept counts its points twice as large, its box halved
    public function testHugePageUsesUserUnit(): void
    {
        $document = new PdfDocument();
        $document->addPage(new PdfCanvas(), 6000.0, 100.0);
        $pdf = $document->output();

        PdfText::assertReadable($pdf);
        $this->assertStringContainsString(' /UserUnit 2 ', PdfText::of($pdf));
        $this->assertSame(1, preg_match('/\/MediaBox \[0 0 ([\d.]+) /', PdfText::of($pdf), $box));
        $this->assertEqualsWithDelta(6000.0 * 72 / 25.4 / 2, (float) $box[1], 0.01);
    }

    // A page readers accept keeps its unit
    public function testA4PageHasNoUserUnit(): void
    {
        $document = new PdfDocument();
        $document->addPage(new PdfCanvas(), 210.0, 297.0);

        $this->assertStringNotContainsString('/UserUnit', PdfText::of($document->output()));
    }
}
