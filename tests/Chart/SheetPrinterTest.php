<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ChartDrawing;
use c975L\GenealogyBundle\Chart\PdfCanvas;
use c975L\GenealogyBundle\Chart\SheetPrinter;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

// A chart printed on one A4 page when it holds there, otherwise as a poster or as named A4 sheets after their plan, past the twenty-six letters of a row
class SheetPrinterTest extends TestCase
{
    private function printer(): SheetPrinter
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new SheetPrinter($translator);
    }

    // A rectangle of a given size, its text as small as asked
    private function drawing(float $width, float $height, float $smallest = 2.4): ChartDrawing
    {
        return new ChartDrawing(new PdfCanvas()->rectangle(0, 0, $width, $height, 'S'), [0.0, 0.0, $width, $height], $smallest);
    }

    public function testTheColumnsAreNamedAsASpreadsheetDoes(): void
    {
        $this->assertSame(['A', 'Z', 'AA', 'AZ', 'BA', 'ZZ', 'AAA'], array_map(SheetPrinter::column(...), [0, 25, 26, 51, 52, 701, 702]));
    }

    public function testASmallChartHoldsOnOneA4Page(): void
    {
        $drawing = $this->drawing(150, 100);

        $this->assertFalse($this->printer()->needsSheets($drawing));
        $this->assertSame(1, substr_count(PdfText::of($this->printer()->sheets($drawing)), '/Type /Page '));
        $this->assertStringContainsString('/MediaBox [0 0 595.275591 841.889764]', PdfText::of($this->printer()->poster($drawing)));
    }

    // Too wide for its text to be reduced: the plan, then every sheet, those past Z named AA and on
    public function testALargeChartIsPrintedOnSheets(): void
    {
        $drawing = $this->drawing(7000, 150);
        $pdf = $this->printer()->sheets($drawing);

        $this->assertTrue($this->printer()->needsSheets($drawing));
        $this->assertSame(1 + 27, substr_count(PdfText::of($pdf), '/Type /Page '));
        $this->assertStringContainsString('(AA1)', PdfText::of($pdf));
        $this->assertSame(1, substr_count(PdfText::of($this->printer()->poster($drawing)), '/Type /Page '));
    }
}
