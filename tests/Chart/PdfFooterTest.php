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
use PHPUnit\Framework\TestCase;

// The footer of a PDF names the file, the page, the day and time and the site after its logo, the bundle standing in for a site stating no name
class PdfFooterTest extends TestCase
{
    public function testTheSiteGivenIsNamed(): void
    {
        $this->assertSame('catalog.pdf · page 2 / 5 · généré le 31/01/2026 14:05 par {logo} catalog.example', TestTwig::pdfFooter('catalog.example')->text('catalog.pdf', 2, 5));
    }

    // The standard fonts of a PDF have no narrow space, which English puts before AM and PM
    public function testTheTimeInEnglishHoldsNoNarrowSpace(): void
    {
        $this->assertSame('catalog.pdf · page 1 / 1 · generated on 1/31/26, 2:05 PM by {logo} catalog.example', TestTwig::pdfFooter('catalog.example', 'en')->text('catalog.pdf', 1, 1));
    }

    public function testTheBundleIsNamedWhenTheSiteStatesNoName(): void
    {
        $this->assertSame('catalog.pdf · page {page} / {pages} · généré le 31/01/2026 14:05 par {logo} ' . PdfFooter::FALLBACK, TestTwig::pdfFooter(' ')->text('catalog.pdf', '{page}', '{pages}'));
    }
}
