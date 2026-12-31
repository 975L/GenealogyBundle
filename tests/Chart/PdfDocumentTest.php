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

    // Letters Helvetica holds embed nothing, thin spaces and unbreakable hyphens included
    public function testHelveticaIsEnoughForWesternLetters(): void
    {
        $document = new PdfDocument();
        $document->addPage(new PdfCanvas()->text("Élodie\u{202F}: Jean\u{2011}Marc", 10, 10, 3), 210.0, 297.0);
        $pdf = $document->output();

        PdfText::assertReadable($pdf);
        $this->assertStringContainsString('/BaseFont /Helvetica ', PdfText::of($pdf));
        $this->assertStringNotContainsString('/FontFile2', PdfText::of($pdf));
        $this->assertStringContainsString("(\xC9lodie\xA0: Jean-Marc) Tj", PdfText::of($pdf));
    }

    // One letter missing in a form is enough for the whole document to be written in DejaVu Sans
    public function testDejaVuIsEmbeddedForAMissingLetter(): void
    {
        $document = new PdfDocument();
        $form = $document->addForm(new PdfCanvas()->text('Wałęsa', 10, 10, 3, bold: true), 0, 0, 50, 50);
        $document->addPage(new PdfCanvas()->form($form)->text('Catalog', 10, 10, 3), 210.0, 297.0);
        $pdf = $document->output();

        PdfText::assertReadable($pdf);
        $text = PdfText::of($pdf);
        $this->assertStringNotContainsString('/Helvetica', $text);
        $this->assertSame(2, substr_count($text, '/FontFile2'));
        $this->assertStringNotContainsString(') Tj', $text);
        $this->assertSame(2, preg_match_all('/ Tz .*<[0-9A-F]+> Tj/', $text));
    }
}
