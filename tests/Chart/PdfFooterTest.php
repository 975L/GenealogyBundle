<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\PdfFooter;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// The footer of a PDF names the file, the page, the day and time and the site after its logo, the bundle standing in for a site stating no name
class PdfFooterTest extends TestCase
{
    public function testTheSiteGivenIsNamed(): void
    {
        $this->assertSame('catalog.pdf · page 2 / 5 · généré le 31/01/2026 14:05 UTC par {logo} catalog.example', TestTwig::pdfFooter('catalog.example')->text('catalog.pdf', 2, 5));
    }

    // The standard fonts of a PDF have no narrow space, which English puts before AM and PM
    public function testTheTimeInEnglishHoldsNoNarrowSpace(): void
    {
        $this->assertSame('catalog.pdf · page 1 / 1 · generated on 1/31/26, 2:05 PM UTC by {logo} catalog.example', TestTwig::pdfFooter('catalog.example', 'en')->text('catalog.pdf', 1, 1));
    }

    // The server's clock being on another timezone than the site
    #[DataProvider('timezones')]
    public function testTheTimeIsThatOfTheSiteAndNamesIt(string $timezone, string $locale, string $expected): void
    {
        $this->assertStringContainsString($expected, TestTwig::pdfFooter('catalog.example', $locale, $timezone)->text('catalog.pdf', 1, 1));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function timezones(): iterable
    {
        yield 'a city' => ['Europe/Paris', 'fr', 'généré le 31/01/2026 15:05 (heure de Paris) par'];
        yield 'a city starting with a vowel' => ['Europe/Amsterdam', 'fr', "(heure d'Amsterdam) par"];
        yield 'in English' => ['Europe/Paris', 'en', '1/31/26, 3:05 PM (Paris time) by'];
        yield 'unknown' => ['Nowhere', 'fr', '31/01/2026 '];
    }

    public function testTheBundleIsNamedWhenTheSiteStatesNoName(): void
    {
        $this->assertSame('catalog.pdf · page {page} / {pages} · généré le 31/01/2026 14:05 UTC par {logo} ' . PdfFooter::FALLBACK, TestTwig::pdfFooter(' ')->text('catalog.pdf', '{page}', '{pages}'));
    }
}
