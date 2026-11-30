<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// A media path is only ever resolved inside the media folder
class MediaFilesTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-media-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->project . '/files/media/Photos/item-1.jpg', 'picture');
        $filesystem->dumpFile($this->project . '/files/secret.txt', 'secret');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testAPathIsResolvedUnderTheFolderOfTheProject(): void
    {
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), $this->project);

        $this->assertSame(realpath($this->project . '/files/media/Photos/item-1.jpg'), $mediaFiles->resolve('Photos/item-1.jpg'));
    }

    public function testAnAbsoluteFolderIsTakenAsItIs(): void
    {
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->project . '/files/media/']), '/elsewhere');

        $this->assertSame($this->project . '/files/media', $mediaFiles->getFolder());
        $this->assertNotNull($mediaFiles->resolve('Photos/item-1.jpg'));
    }

    public function testTheDefaultFolderIsUnderVar(): void
    {
        $this->assertSame('/project/var/genealogy/media', new MediaFiles(new TestConfig(), '/project')->getFolder());
    }

    public function testNothingOutsideTheFolderNorMissingIsResolved(): void
    {
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), $this->project);

        $this->assertNull($mediaFiles->resolve('../secret.txt'));
        $this->assertNull($mediaFiles->resolve('Photos/missing.jpg'));
        $this->assertNull($mediaFiles->resolve('Photos'));
        $this->assertNull($mediaFiles->resolve("Photos/item-1.jpg\0"));
    }
}
