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
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

// A chart printed on one A4 page when it holds there, otherwise as a poster or as named A4 sheets after their plan, past the twenty-six letters of a row
class SheetPrinterTest extends TestCase
{
    private function printer(): SheetPrinter
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new SheetPrinter($translator, TestTwig::pdfFooter('catalog.example'));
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
        $this->assertSame(1, substr_count(PdfText::of($this->printer()->sheets($drawing, 'catalog.pdf')), '/Type /Page '));
        $this->assertStringContainsString('/MediaBox [0 0 595.275591 841.889764]', PdfText::of($this->printer()->poster($drawing, 'catalog.pdf')));
    }

    // Too wide for its text to be reduced: the plan, then every sheet, those past Z named AA and on
    public function testALargeChartIsPrintedOnSheets(): void
    {
        $drawing = $this->drawing(7000, 150);
        $pdf = $this->printer()->sheets($drawing, 'catalog.pdf');

        $this->assertTrue($this->printer()->needsSheets($drawing));
        $this->assertSame(1 + 27, substr_count(PdfText::of($pdf), '/Type /Page '));
        $this->assertStringContainsString('(AA1)', PdfText::of($pdf));
        $this->assertSame(1, substr_count(PdfText::of($this->printer()->poster($drawing, 'catalog.pdf')), '/Type /Page '));
    }

    // Every page names the file, its number, the page count and the site, the sheets in their left margin as on the plan
    public function testEveryPageCarriesTheFooter(): void
    {
        $sheets = PdfText::of($this->printer()->sheets($this->drawing(7000, 150), 'catalog.pdf'));
        $poster = PdfText::of($this->printer()->poster($this->drawing(100, 100), 'catalog.pdf'));

        $this->assertSame(28, substr_count($sheets, '(catalog.pdf'));
        $this->assertStringContainsString('page 28 / 28', $sheets);
        $this->assertStringContainsString('catalog.example)', $sheets);
        $this->assertSame(1, substr_count($poster, '(catalog.pdf'));
        $this->assertStringContainsString('page 1 / 1', $poster);
        $this->assertStringNotContainsString('{logo}', $sheets . $poster);
        $this->assertStringNotContainsString('/Image', $sheets . $poster);
    }

    // The name of the site leads to it on every page, along the left margin of the sheets, and nowhere when the site states no address
    public function testTheNameOfTheSiteLeadsToItOnEveryPage(): void
    {
        $sheets = PdfText::of($this->printer()->sheets($this->drawing(7000, 150), 'catalog.pdf'));
        $poster = PdfText::of($this->printer()->poster($this->drawing(100, 100), 'catalog.pdf'));

        $this->assertSame(28, substr_count($sheets, '/URI (https://catalog.example)'));
        $this->assertSame(1, substr_count($poster, '/URI (https://catalog.example)'));

        // Wider than high at the bottom of the poster, higher than wide in the margin of a sheet
        $this->assertGreaterThan(1, $this->lastLinkRatio($poster));
        $this->assertLessThan(1, $this->lastLinkRatio($sheets));

        $nameless = new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter())->poster($this->drawing(100, 100), 'catalog.pdf');
        $this->assertStringNotContainsString('/URI (', PdfText::of($nameless));
    }

    // The width of the last link of a file for a height of 1
    private function lastLinkRatio(string $text): float
    {
        preg_match_all('#/Rect \[(\S+) (\S+) (\S+) (\S+)\]#', $text, $matches, \PREG_SET_ORDER);
        [, $left, $bottom, $right, $top] = array_map(floatval(...), end($matches));

        return ($right - $left) / ($top - $bottom);
    }

    // The site's logo is held once by the file and drawn on every page, before the name of the site
    public function testTheLogoStandsBeforeTheSiteOnEveryPage(): void
    {
        $projectDir = sys_get_temp_dir() . uniqid('/sheet-logo-');
        mkdir($projectDir . '/public', 0o755, true);
        imagepng(imagecreatetruecolor(4, 2), $projectDir . '/public/logo.png');

        try {
            $sheets = PdfText::of(new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter('catalog.example'), $projectDir)->sheets($this->drawing(7000, 150), 'catalog.pdf'));
        } finally {
            unlink($projectDir . '/public/logo.png');
            rmdir($projectDir . '/public');
            rmdir($projectDir);
        }

        $this->assertSame(1, substr_count($sheets, '/Subtype /Image /Width 4 /Height 2'));
        $this->assertSame(28, substr_count($sheets, '/Im1 Do'));
        $this->assertSame(28, substr_count($sheets, '( catalog.example)'));
    }

    // A tall logo is brought down to a footer's needs before the PDF holds it
    public function testALargeLogoIsScaledDown(): void
    {
        $projectDir = sys_get_temp_dir() . uniqid('/sheet-logo-');
        mkdir($projectDir . '/public', 0o755, true);
        imagepng(imagecreatetruecolor(800, 400), $projectDir . '/public/logo.png');

        try {
            $poster = PdfText::of(new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter('catalog.example'), $projectDir)->poster($this->drawing(100, 100), 'catalog.pdf'));
        } finally {
            unlink($projectDir . '/public/logo.png');
            rmdir($projectDir . '/public');
            rmdir($projectDir);
        }

        $this->assertStringContainsString('/Subtype /Image /Width 128 /Height 64', $poster);
    }
}
