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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmbeddedFontTest extends TestCase
{
    // A text and whether Helvetica lacks one of its letters
    /** @return iterable<string, array{string, bool}> */
    public static function texts(): iterable
    {
        yield 'nothing' => ['', false];
        yield 'western accents' => ['Élodie Müller – œuvre · 10 €', false];
        yield 'a question mark' => ['?', false];
        yield 'polish' => ['Łódź', true];
        yield 'greek' => ['Αθήνα', true];
        yield 'cyrillic' => ['Иван', true];
    }

    // Only the letters past Windows-1252 ask for the font
    #[DataProvider('texts')]
    public function testIsNeededBy(string $text, bool $needed): void
    {
        $this->assertSame($needed, EmbeddedFont::isNeededBy($text));
    }

    // Each letter has a glyph of its own, told back by the table of letters, in a file cut down to them
    public function testTheFontHoldsTheLettersOfTheText(): void
    {
        $font = EmbeddedFont::of('Łódź', false);
        $glyphs = str_split($font->encode('Łódź'), 4);

        $this->assertCount(4, array_unique($glyphs));
        foreach (['0141', '00F3', '0064', '017A'] as $index => $code) {
            $this->assertStringContainsString(\sprintf("<%s> <%s>\n", $glyphs[$index], $code), $font->unicode());
        }
        $this->assertGreaterThan(0.0, $font->textWidth('Łódź', 10));
        $this->assertLessThan(50000, \strlen($font->data()));
    }

    // A letter DejaVu Sans lacks, or one it was not cut down to, is written as a question mark
    public function testAnUnknownLetterIsAQuestionMark(): void
    {
        $font = EmbeddedFont::of('北', false);

        $this->assertSame($font->encode('??'), $font->encode('北Ł'));
    }

    // The name starts with six letters of its own, the same for the same letters, another one for the bold
    public function testTheNameIsTagged(): void
    {
        $name = static fn (string $text, bool $bold): string => 1 === preg_match('#/FontName /([A-P]{6}\+DejaVuSans(?:-Bold)?) #', EmbeddedFont::of($text, $bold)->descriptor(9), $match) ? $match[1] : '';

        $this->assertStringEndsWith('+DejaVuSans', $name('Łódź', false));
        $this->assertStringEndsWith('+DejaVuSans-Bold', $name('Łódź', true));
        $this->assertSame($name('Łódź', false), $name('Łódź', false));
        $this->assertNotSame($name('Łódź', false), $name('Łódźka', false));
    }
}
