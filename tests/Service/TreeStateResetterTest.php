<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\TreeStateInterface;
use c975L\GenealogyBundle\Service\TreeStateResetter;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// Every service keeping a part of the tree forgets it when a site reads another tree within the same process
class TreeStateResetterTest extends TestCase
{
    // Each service tagged is reset once
    public function testEveryServiceKeepingTheTreeIsReset(): void
    {
        $state = $this->createMock(TreeStateInterface::class);
        $state->expects($this->once())->method('reset');

        new TreeStateResetter([$state])->reset();
    }

    // The documents listed for a tree are read again once reset, never those of the tree read before
    public function testTheDocumentsOfTheTreeReadBeforeAreForgotten(): void
    {
        $folder = sys_get_temp_dir() . '/genealogy-tree-state-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($folder . '/item-1/item-1.jpg', 'item-1');
        $library = new DocumentLibrary(new MediaFiles(new TestConfig(['genealogy-media-folder' => $folder]), '/'));

        try {
            $this->assertSame(['item-1'], $library->folders());
            $filesystem->remove($folder . '/item-1');
            $this->assertSame(['item-1'], $library->folders());
            new TreeStateResetter([$library])->reset();
            $this->assertSame([], $library->folders());
        } finally {
            $filesystem->remove($folder);
        }
    }
}
