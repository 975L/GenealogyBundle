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
use c975L\GenealogyBundle\Chart\SheetPrinter;
use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class WheelPdfTest extends TestCase
{
    private function wheelPdf(): WheelPdf
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new WheelPdf($translator, new SheetPrinter($translator), new EventActs(TestEntityManager::create(), TestTwig::urlGenerator()), TestTwig::urlGenerator());
    }

    // The cross-reference table points at every object, as a reader expects
    private function assertReadablePdf(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertMatchesRegularExpression('/startxref\n(\d+)\n/', $pdf);
        preg_match('/startxref\n(\d+)\n/', $pdf, $match);
        $this->assertSame('xref', substr($pdf, (int) $match[1], 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertStringStartsWith(($index + 1) . ' 0 obj', substr($pdf, (int) $offset, 12));
        }
    }

    // The poster is one page as large as the wheel and its title
    public function testPosterIsOnePage(): void
    {
        $pdf = $this->wheelPdf()->poster(ChartFixture::tree());

        $this->assertReadablePdf($pdf);
        $this->assertStringContainsString('/Count 1 ', $pdf);
        $this->assertStringContainsString('(chart.title) Tj', $pdf);
        $this->assertStringContainsString('(SURNAME-FF) Tj', $pdf);
        $this->assertStringContainsString('/URI (https://example.test/genealogy_person/' . ChartFixture::tree()->getXref() . ')', $pdf);
    }

    // The sheets are the plan then a full grid of A4 pages, the first one left uncut
    public function testSheetsAreAPlanAndAFullGrid(): void
    {
        $pdf = $this->wheelPdf()->sheets(ChartFixture::tree());

        $this->assertReadablePdf($pdf);
        preg_match('/\/Count (\d+) /', $pdf, $count);
        preg_match_all('/\/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $boxes);
        $this->assertGreaterThan(1, (int) $count[1]);
        $this->assertCount((int) $count[1], $boxes[0]);
        $this->assertSame(1, substr_count($pdf, '(chart.sheet_cut_none'));
        $this->assertStringContainsString('(chart.plan_title) Tj', $pdf);
    }

    // A small wheel is widened to hold its whole title, never cut by the page
    public function testTheTitleHoldsOnASmallWheel(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key, array $parameters = []): string => 'chart.title' === $key ? 'Ascendance de ' . $parameters['%name%'] : $key);
        $person = ChartFixture::person('a')->setName(str_repeat('Given ', 8), 'Surname');
        $pdf = new WheelPdf($translator, new SheetPrinter($translator), new EventActs(TestEntityManager::create(), TestTwig::urlGenerator()), TestTwig::urlGenerator())->poster($person);

        preg_match('/\/BBox \[([-\d.]+) [-\d.]+ ([-\d.]+) /', $pdf, $box);
        $this->assertGreaterThan(PdfCanvas::textWidth('Ascendance de ' . $person->getFullName(), 12, true), (float) $box[2] - (float) $box[1]);
    }
}
