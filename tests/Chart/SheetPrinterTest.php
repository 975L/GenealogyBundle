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
use c975L\GenealogyBundle\Tests\Fixtures\TestQrCode;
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

        return new SheetPrinter($translator, TestTwig::pdfFooter('catalog.example'), TestTwig::personQrCode());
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

        $nameless = new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter(), TestTwig::personQrCode())->poster($this->drawing(100, 100), 'catalog.pdf');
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
            $sheets = PdfText::of(new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter('catalog.example'), TestTwig::personQrCode(), $projectDir)->sheets($this->drawing(7000, 150), 'catalog.pdf'));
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
            $poster = PdfText::of(new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter('catalog.example'), TestTwig::personQrCode(), $projectDir)->poster($this->drawing(100, 100), 'catalog.pdf'));
        } finally {
            unlink($projectDir . '/public/logo.png');
            rmdir($projectDir . '/public');
            rmdir($projectDir);
        }

        $this->assertStringContainsString('/Subtype /Image /Width 128 /Height 64', $poster);
    }

    // The drawing of a rectangle leading to an address
    private function coded(float $width, float $height, string $reference = ''): ChartDrawing
    {
        return new ChartDrawing(new PdfCanvas(), [0.0, 0.0, $width, $height], 2.4, 'https://catalog.example/item-1', $reference);
    }

    // The areas of a file leading to the address of the drawing, in millimetres: left, bottom, width, height
    /** @return list<array{int, int, int, int}> */
    private function codes(string $pdf): array
    {
        preg_match_all('#/Rect \[(\S+) (\S+) (\S+) (\S+)\][^(]*\(https://catalog\.example/item-1\)#', PdfText::of($pdf), $matches, \PREG_SET_ORDER);
        $mm = static fn (string $points): float => (float) $points * 25.4 / 72;

        return array_map(static fn (array $rect): array => [(int) round($mm($rect[1])), (int) round($mm($rect[2])), (int) round($mm($rect[3]) - $mm($rect[1])), (int) round($mm($rect[4]) - $mm($rect[2]))], $matches);
    }

    // The code keeps its size on a page the chart is reduced on, at the bottom right within the printer's border
    public function testTheQrCodeKeepsItsSizeOnAReducedPage(): void
    {
        $poster = $this->printer()->poster($this->coded(280, 200), 'catalog.pdf');

        $this->assertSame([[276, 5, 16, 16]], $this->codes($poster));
        $this->assertSame(1, substr_count(PdfText::of($poster), '/Subtype /Image /Width 300 /Height 300'));
    }

    // On a poster as large as its chart, the code stands below the chart, as far from the edge of the page as on A4
    public function testTheQrCodeStandsBelowALargePoster(): void
    {
        $this->assertSame([[979, 5, 16, 16]], $this->codes($this->printer()->poster($this->coded(1000, 800), 'catalog.pdf')));
    }

    // On sheets, the plan and the corner of the last sheet carry the code, held once by the file
    public function testTheQrCodeIsOnThePlanAndOnTheLastSheet(): void
    {
        $sheets = $this->printer()->sheets($this->coded(1000, 800), 'catalog.pdf');

        $this->assertCount(2, $this->codes($sheets));
        $this->assertSame([189, 5, 16, 16], $this->codes($sheets)[0]);
        $this->assertSame(1, substr_count(PdfText::of($sheets), '/Subtype /Image'));
        $this->assertSame(2, substr_count(PdfText::of($sheets), '/Im1 Do'));
    }

    // The reference stands under the code, which rises by its line: on a reduced page, a large poster, the plan and the last sheet
    public function testTheReferenceStandsUnderTheQrCode(): void
    {
        $poster = $this->printer()->poster($this->coded(280, 200, 'I27'), 'catalog.pdf');
        $sheets = $this->printer()->sheets($this->coded(1000, 800, 'I27'), 'catalog.pdf');

        $this->assertSame([[276, 10, 16, 16]], $this->codes($poster));
        $this->assertSame(1, substr_count(PdfText::of($poster), '(I27) Tj'));
        $this->assertSame([[979, 10, 16, 16]], $this->codes($this->printer()->poster($this->coded(1000, 800, 'I27'), 'catalog.pdf')));
        $this->assertSame([189, 10, 16, 16], $this->codes($sheets)[0]);
        $this->assertSame(2, substr_count(PdfText::of($sheets), '(I27) Tj'));
    }

    // An id wider than the code is written smaller, never over the chart nor the edge of the page
    public function testALongReferenceIsReducedToTheCode(): void
    {
        $text = PdfText::of($this->printer()->poster($this->coded(280, 200, 'INDIVIDUAL-0000027'), 'catalog.pdf'));

        $this->assertSame(1, preg_match('#/F2 (\S+) Tf [^(]*\(INDIVIDUAL-0000027\) Tj#', $text, $match));
        $this->assertLessThanOrEqual(16.01, PdfCanvas::textWidth('INDIVIDUAL-0000027', (float) $match[1], true));
    }

    // An application drawing its own picture, higher than wide, gives its size: the chart, the plan and the reference make room for it
    public function testAnApplicationGivesTheSizeOfItsQrCode(): void
    {
        $printer = new SheetPrinter(TestTwig::translator(), TestTwig::pdfFooter(), new TestQrCode());
        $poster = $printer->poster($this->coded(280, 200, 'INDIVIDUAL-0000027'), 'catalog.pdf');

        $this->assertSame([[270, 10, 22, 24]], $this->codes($poster));
        $this->assertStringContainsString('/Subtype /Image /Width 440 ', PdfText::of($poster));
        $this->assertSame(1, preg_match('#/F2 (\S+) Tf [^(]*\(INDIVIDUAL-0000027\) Tj#', PdfText::of($poster), $match));
        $width = PdfCanvas::textWidth('INDIVIDUAL-0000027', (float) $match[1], true);
        $this->assertGreaterThan(16.01, $width);
        $this->assertLessThanOrEqual(22.01, $width);

        // A poster as large as its chart is taller by what the picture adds
        $large = $this->coded(1000, 800);
        $this->assertEqualsWithDelta($this->pageHeight($this->printer()->poster($large, 'catalog.pdf')) + 8.0, $this->pageHeight($printer->poster($large, 'catalog.pdf')), 0.01);
        $this->assertSame([183, 5, 22, 24], $this->codes($printer->sheets($large, 'catalog.pdf'))[0]);
    }

    // The height of the first page of a file, in millimetres
    private function pageHeight(string $pdf): float
    {
        $this->assertSame(1, preg_match('#/MediaBox \[0 0 \S+ ([\d.]+)\]#', PdfText::of($pdf), $match));

        return (float) $match[1] * 25.4 / 72;
    }

    // A drawing without an address keeps its page whole
    public function testNoQrCodeWithoutAnAddress(): void
    {
        $poster = $this->printer()->poster($this->drawing(280, 200), 'catalog.pdf');

        $this->assertSame([], $this->codes($poster));
        $this->assertStringNotContainsString('/Image', PdfText::of($poster));
    }
}
