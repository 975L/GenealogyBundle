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
use PHPUnit\Framework\TestCase;

class PdfCanvasTest extends TestCase
{
    // Text is written in WinAnsi, its brackets and backslashes escaped, centred by its measured width
    public function testTextIsEncodedAndEscaped(): void
    {
        $content = new PdfCanvas()->text('é (a\\b)', 10, 20, 2)->getContent();

        $this->assertStringContainsString("(\xE9 \\(a\\\\b\\)) Tj", $content);
        $this->assertStringContainsString('/F1 2 Tf', $content);
    }

    // Widths come from Helvetica's metrics, bold a little wider
    public function testTextWidth(): void
    {
        $this->assertEqualsWithDelta(0.556 * 10, PdfCanvas::textWidth('0', 10), 1e-9);
        $this->assertGreaterThan(PdfCanvas::textWidth('SAMPLE', 10), PdfCanvas::textWidth('SAMPLE', 10, true));
    }

    // Numbers without exponent nor useless zeros, a full circle drawn as four curves
    public function testNumbersAndArcs(): void
    {
        $content = new PdfCanvas()->transform(1, 0, 0, 1, 0.000001, -2.5)->sector(0, 0, 0, 10, 0, 2 * M_PI)->getContent();

        $this->assertStringContainsString('1 0 0 1 0 -2.5 cm', $content);
        $this->assertSame(8, substr_count($content, ' c' . "\n"));
    }

    // A flat or upright line is one area, a slanting one squares along it, none of them wider than the line is high
    public function testTurnedLinks(): void
    {
        $this->assertCount(1, new PdfCanvas()->turnedLink(0, 0, 20, 2, 0, 'item-1')->getLinks());
        $this->assertCount(1, new PdfCanvas()->turnedLink(0, 0, 20, 2, 90, 'item-1')->getLinks());

        $links = new PdfCanvas()->turnedLink(0, 0, 20, 2, 45, 'item-1')->getLinks();
        $this->assertCount(10, $links);
        foreach ($links as $link) {
            $this->assertEqualsWithDelta(2.0, $link['width'], 0.001);
            $this->assertLessThan(1.5, abs($link['x'] + $link['width'] / 2 - ($link['y'] + $link['height'] / 2)));
        }
    }
}
