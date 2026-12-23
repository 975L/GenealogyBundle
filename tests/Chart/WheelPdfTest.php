<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Chart\PdfCanvas;
use c975L\GenealogyBundle\Chart\SheetPrinter;
use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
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

        return new WheelPdf($translator, new SheetPrinter($translator, TestTwig::pdfFooter(), TestTwig::personQrCode()), new EventActs(TestEntityManager::create(), TestTwig::urlGenerator()), TestTwig::urlGenerator(), new DocumentName($translator), TestTwig::personUrls());
    }

    // The poster is one page as large as the wheel and its title
    public function testPosterIsOnePage(): void
    {
        $pdf = $this->wheelPdf()->poster($root = ChartFixture::tree());

        PdfText::assertReadable($pdf);
        $this->assertStringContainsString('/Count 1 ', PdfText::of($pdf));
        $this->assertStringContainsString('/Filter /FlateDecode', $pdf);
        $this->assertStringContainsString('(chart.title) Tj', PdfText::of($pdf));
        $this->assertStringContainsString('(SURNAME-FF) Tj', PdfText::of($pdf));
        $this->assertStringContainsString('/URI (https://example.test/genealogy_person/' . $root->getUid() . ')', PdfText::of($pdf));
    }

    // The sheets are the plan then a full grid of A4 pages, the first one left uncut
    public function testSheetsAreAPlanAndAFullGrid(): void
    {
        $pdf = $this->wheelPdf()->sheets(ChartFixture::tree());

        PdfText::assertReadable($pdf);
        $pdf = PdfText::of($pdf);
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
        $pdf = new WheelPdf($translator, new SheetPrinter($translator, TestTwig::pdfFooter(), TestTwig::personQrCode()), new EventActs(TestEntityManager::create(), TestTwig::urlGenerator()), TestTwig::urlGenerator(), new DocumentName($translator), TestTwig::personUrls())->poster($person);

        preg_match('/\/BBox \[([-\d.]+) [-\d.]+ ([-\d.]+) /', $pdf, $box);
        $this->assertGreaterThan(PdfCanvas::textWidth('Ascendance de ' . $person->getFullName(), 12, true), (float) $box[2] - (float) $box[1]);
    }
}
