<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Media\TreeFolders;
use PHPUnit\Framework\TestCase;

class TreeFoldersTest extends TestCase
{
    public function testAFolderIsUnderTheRoot(): void
    {
        $folders = new TreeFolders('/project/' . TreeFolders::ROOT);

        $this->assertSame('/project/private/medias/genealogy/thumbnails', $folders->get('thumbnails'));
        $this->assertSame('/project/private/medias/genealogy/prints/book', $folders->get('/prints/book/'));
    }
}
