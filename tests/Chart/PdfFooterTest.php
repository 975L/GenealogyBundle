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

// The footer of a PDF names the file, the page and the site, the bundle standing in for a site stating no name
class PdfFooterTest extends TestCase
{
    public function testTheSiteGivenIsNamed(): void
    {
        $this->assertSame('catalog.pdf · page 2 / 5 · généré par catalog.example', TestTwig::pdfFooter('catalog.example')->text('catalog.pdf', 2, 5));
    }

    public function testTheBundleIsNamedWhenTheSiteStatesNoName(): void
    {
        $this->assertSame('catalog.pdf · page {page} / {pages} · généré par ' . PdfFooter::FALLBACK, TestTwig::pdfFooter(' ')->text('catalog.pdf', '{page}', '{pages}'));
    }
}
