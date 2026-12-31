<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\EmbeddedFont;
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

    // The narrow spaces and the hyphen Windows-1252 lacks are written as their usual form, asking for no other font
    public function testNarrowSpacesAndHyphensStayInHelvetica(): void
    {
        $canvas = new PdfCanvas()->text("a\u{202F}b\u{2009}c\u{2011}d", 10, 20, 2);

        $this->assertFalse(EmbeddedFont::isNeededBy($canvas->getTexts()));
        $this->assertStringContainsString("(a\xA0b\xA0c-d) Tj", $canvas->getContent());
    }

    // The texts are given back whole or by weight, what is not a text left out
    public function testTextsByWeight(): void
    {
        $canvas = new PdfCanvas()->text('one', 0, 0, 2)->line(0, 0, 1, 1)->text('two', 0, 0, 2, 0, true);

        $this->assertSame(['onetwo', 'one', 'two'], [$canvas->getTexts(), $canvas->getTexts(false), $canvas->getTexts(true)]);
    }

    // A text in an embedded font takes the width Helvetica gives it, whatever its own
    public function testAnEmbeddedFontKeepsTheWidth(): void
    {
        $fonts = [EmbeddedFont::of('Łódź', false), EmbeddedFont::of('Łódź', true)];
        $content = new PdfCanvas()->text('Łódź', 0, 0, 10, 0, true)->getContent($fonts);

        $this->assertSame(1, preg_match('#^BT /F2 10 Tf ([\d.]+) Tz .* <' . $fonts[1]->encode('Łódź') . '> Tj ET$#m', $content, $match));
        $this->assertEqualsWithDelta(PdfCanvas::textWidth('Łódź', 10, true), $fonts[1]->textWidth('Łódź', 10) * (float) $match[1] / 100, 0.001);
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
