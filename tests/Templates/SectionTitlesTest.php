<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Templates;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

// SiteBundle centres a bare heading: the title of a section or of a part of it says how it is aligned
class SectionTitlesTest extends TestCase
{
    // The PDFs, which have their own styles
    private const array PDF = ['book/', 'lineage/ancestor_implexes.html.twig'];

    public function testNoHeadingIsLeftBare(): void
    {
        $bare = [];
        foreach (new Finder()->files()->in(\dirname(__DIR__, 2) . '/templates')->name('*.html.twig')->notPath(self::PDF) as $file) {
            preg_match_all('~<h[23]\b(?![^>]*\bclass=)[^>]*>~', $file->getContents(), $headings);
            foreach ($headings[0] as $heading) {
                $bare[] = $file->getRelativePathname() . ': ' . $heading;
            }
        }

        $this->assertSame([], $bare);
    }
}
