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
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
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

    public function testTheDefaultFolderIsUnderPrivate(): void
    {
        $this->assertSame('/project/private/medias/genealogy/medias', new MediaFiles(new TestConfig(), '/project')->getFolder());
    }

    public function testTheFoldersLeftAtTheirDefaultFollowTheFoldersOfTheTree(): void
    {
        $folders = new TestFolders(['medias' => '/trees/family-1/medias', 'exports' => '/trees/family-1/exports']);

        $this->assertSame('/trees/family-1/medias', new MediaFiles(new TestConfig(['genealogy-media-folder' => 'private/medias/genealogy/medias']), '/project', $folders)->getFolder());
        $this->assertSame('/trees/family-1/exports', new MediaFiles(new TestConfig(), '/project', $folders)->getExportsFolder());
        $this->assertSame('/project/files/media', new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), '/project', $folders)->getFolder());
    }

    public function testNothingOutsideTheFolderNorMissingIsResolved(): void
    {
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), $this->project);

        $this->assertNull($mediaFiles->resolve('../secret.txt'));
        $this->assertNull($mediaFiles->resolve('Photos/missing.jpg'));
        $this->assertNull($mediaFiles->resolve('Photos'));
        $this->assertNull($mediaFiles->resolve("Photos/item-1.jpg\0"));
    }

    // A name written before its file was given the ids of its people still opens it, never one of several nor one out of the folder
    public function testAFormerNameOpensTheFileNowEndingWithIds(): void
    {
        $filesystem = new Filesystem();
        foreach (['media/Photos/item-2-I1-I2.jpg', 'media/Photos/item-3-I1.jpg', 'media/Photos/item-3-I2.jpg', 'secret-I1.txt'] as $file) {
            $filesystem->dumpFile($this->project . '/files/' . $file, 'picture');
        }
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), $this->project);

        $this->assertSame(realpath($this->project . '/files/media/Photos/item-2-I1-I2.jpg'), $mediaFiles->resolve('Photos/item-2.jpg'));
        $this->assertNull($mediaFiles->resolve('Photos/item-2.pdf'));
        $this->assertNull($mediaFiles->resolve('Photos/item-3.jpg'));
        $this->assertNull($mediaFiles->resolve('../secret.txt'));
    }

    // Only the saves of the exports folder are offered, by their name and with an extension of a save
    public function testTheExportsOfTheFolder(): void
    {
        $filesystem = new Filesystem();
        foreach (['item.ged', 'item.pdf', 'copy.db'] as $file) {
            $filesystem->dumpFile($this->project . '/files/exports/' . $file, 'save');
        }
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media', 'genealogy-exports-folder' => 'files/exports']), $this->project);

        $this->assertSame(['item.ged', 'item.pdf'], array_map(static fn (\SplFileInfo $file): string => $file->getFilename(), $mediaFiles->exports()));
        $this->assertSame(realpath($this->project . '/files/exports/item.ged'), $mediaFiles->resolveExport('item.ged'));
        $this->assertNull($mediaFiles->resolveExport('copy.db'));
        $this->assertNull($mediaFiles->resolveExport('../media/Photos/item-1.jpg'));
        $this->assertNull($mediaFiles->resolveExport('missing.ged'));
    }

    // The saves are looked for in their default folder, nothing offered while it is missing
    public function testTheDefaultExportsFolderIsUnderPrivate(): void
    {
        $mediaFiles = new MediaFiles(new TestConfig(), $this->project);

        $this->assertSame($this->project . '/private/medias/genealogy/exports', $mediaFiles->getExportsFolder());
        $this->assertSame([], $mediaFiles->exports());
        $this->assertNull($mediaFiles->resolveExport('item.ged'));
    }

    // A path in sub-folders falls back on its file name when the media folder is kept flat, the whole path first
    public function testAPathFallsBackOnItsFileName(): void
    {
        new Filesystem()->dumpFile($this->project . '/files/media/item-2.jpg', 'flat');
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'files/media']), $this->project);

        $this->assertSame(realpath($this->project . '/files/media/item-2.jpg'), $mediaFiles->resolve('Photos/item-2.jpg'));
        $this->assertSame(realpath($this->project . '/files/media/Photos/item-1.jpg'), $mediaFiles->resolve('Photos/item-1.jpg'));
        $this->assertNull($mediaFiles->resolve('../files/secret.txt'));
    }

    // The versions of a drawing are matched as text, a "*" of the prefix never taken for a pattern
    public function testTheVersionsOfADrawing(): void
    {
        $filesystem = new Filesystem();
        foreach (['I*-0123456789abcdef.jpg', 'I1-0123456789abcdef.jpg', 'I*-0123456789abcdef.pdf', 'I*-other.jpg'] as $file) {
            $filesystem->dumpFile($this->project . '/drawings/' . $file, 'item-1');
        }

        $this->assertSame([$this->project . '/drawings/I*-0123456789abcdef.jpg'], MediaFiles::versions($this->project . '/drawings', 'I*', 'jpg'));
        $this->assertSame([], MediaFiles::versions($this->project . '/missing', 'I1', 'jpg'));
    }
}
