<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Media\DrawingFolders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// The folders of the documents the bundle no longer draws
final class DrawingFoldersTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/c975l-genealogy-drawing-folders-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // A retired folder left on disk is given to remove, unless an application claims it
    public function testARetiredFolder(): void
    {
        $this->assertSame([], DrawingFolders::retired($this->folder, []));

        new Filesystem()->mkdir($this->folder . '/' . DrawingFolders::BOOKS);

        $this->assertSame([$this->folder . '/' . DrawingFolders::BOOKS], DrawingFolders::retired($this->folder, ['item']));
        $this->assertSame([], DrawingFolders::retired($this->folder, [DrawingFolders::BOOKS]));
    }
}
