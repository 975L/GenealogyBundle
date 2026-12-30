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
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// A thumbnail is drawn once, kept while its source stays the same, drawn again under another name once it changes, and pruned when no media leads to it
#[RequiresPhpExtension('imagick')]
class ThumbnailStoreTest extends TestCase
{
    private string $project;

    private ThumbnailStore $thumbnailStore;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-thumbnails-' . bin2hex(random_bytes(4));
        new Filesystem()->mkdir($this->project . '/media/Photos');
        $this->picture('item-1.png', 1200);
        $this->thumbnailStore = new ThumbnailStore(new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media']), $this->project), new TestFolders(['thumbnails' => $this->project . '/thumbnails']));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testAThumbnailIsDrawnNarrowedAndKept(): void
    {
        $thumbnail = (string) $this->thumbnailStore->get('Photos/item-1.png');

        $this->assertFileExists($thumbnail);
        $this->assertStringEndsWith('.webp', $thumbnail);
        $this->assertSame('image/webp', mime_content_type($thumbnail));
        $this->assertSame(400, getimagesize($thumbnail)[0] ?? null);

        // Drawn once: the file met again is the same, untouched
        $drawnAt = filemtime($thumbnail);
        touch($thumbnail, (int) $drawnAt - 100);
        $this->assertSame($thumbnail, $this->thumbnailStore->get('Photos/item-1.png'));
        $this->assertSame((int) $drawnAt - 100, filemtime($thumbnail));
    }

    public function testAChangedSourceGetsANewThumbnailAndTheOldOneIsPruned(): void
    {
        $first = (string) $this->thumbnailStore->get('Photos/item-1.png');
        $this->picture('item-1.png', 800);
        touch($this->project . '/media/Photos/item-1.png', time() + 10);
        clearstatcache();
        $second = (string) $this->thumbnailStore->get('Photos/item-1.png');

        $this->assertNotSame($first, $second);
        $this->assertSame(1, $this->thumbnailStore->prune(['Photos/item-1.png']));
        $this->assertFileDoesNotExist($first);
        $this->assertFileExists($second);
    }

    // A JPEG left from before the WebP thumbnails, named after no media, goes at the next prune
    public function testAJpegThumbnailLeftFromBeforeIsPruned(): void
    {
        $kept = (string) $this->thumbnailStore->get('Photos/item-1.png');
        new Filesystem()->dumpFile($this->project . '/thumbnails/item-1.jpg', 'legacy');

        $this->assertSame(1, $this->thumbnailStore->prune(['Photos/item-1.png']));
        $this->assertFileExists($kept);
        $this->assertFileDoesNotExist($this->project . '/thumbnails/item-1.jpg');
    }

    // The previews of the PDF, kept in the same folder under names of their own, are none of its business
    public function testThePreviewsOfThePdfAreNotPruned(): void
    {
        $preview = $this->project . '/thumbnails/roue-I1-fr-' . str_repeat('a', 16) . '.webp';
        new Filesystem()->dumpFile($preview, 'preview');

        $this->assertSame(0, $this->thumbnailStore->prune([]));
        $this->assertFileExists($preview);
    }

    // A book embeds a JPEG beside the WebP of the pages, both kept while their media leads to them
    public function testABookGetsAJpegKeptBesideTheWebp(): void
    {
        $page = (string) $this->thumbnailStore->get('Photos/item-1.png');
        $book = (string) $this->thumbnailStore->get('Photos/item-1.png', ThumbnailStore::FOR_BOOK);

        $this->assertSame('image/jpeg', mime_content_type($book));
        $this->assertSame(basename($page, '.webp'), basename($book, '.jpg'));
        $this->assertSame(0, $this->thumbnailStore->prune(['Photos/item-1.png']));
        $this->assertSame(2, $this->thumbnailStore->prune([]));
    }

    public function testNothingIsDrawnForAMissingFileOrAnotherKind(): void
    {
        new Filesystem()->dumpFile($this->project . '/media/Photos/item-2.txt', 'text');

        $this->assertNull($this->thumbnailStore->get('Photos/missing.png'));
        $this->assertNull($this->thumbnailStore->get('Photos/item-2.txt'));
        $this->assertFalse(ThumbnailStore::canDraw('Photos/item-2.txt'));
    }

    public function testAnUnreadableFileGivesNoThumbnailAndLeavesNothingBehind(): void
    {
        new Filesystem()->dumpFile($this->project . '/media/Photos/item-3.jpg', 'not a picture');

        $this->assertNull($this->thumbnailStore->get('Photos/item-3.jpg'));
        $this->assertSame([], glob($this->project . '/thumbnails/*') ?: []);
    }

    // An SVG named as a photo is not decoded, since it would draw another file of the server
    public function testAnSvgNamedAsAPhotoIsNotDrawn(): void
    {
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="60" height="60"><image xlink:href="' . $this->project . '/media/Photos/item-1.png" width="60" height="60"/></svg>';
        foreach (['item-4.jpg', 'item-5.pdf'] as $name) {
            new Filesystem()->dumpFile($this->project . '/media/Photos/' . $name, $svg);

            $this->assertNull($this->thumbnailStore->get('Photos/' . $name));
        }
    }

    // A picture named with another extension than its own is still drawn, the first frame asked for included
    public function testAPictureOfAnotherExtensionIsDrawn(): void
    {
        new Filesystem()->copy($this->project . '/media/Photos/item-1.png', $this->project . '/media/Photos/item-6.jpg');

        $this->assertNotNull($this->thumbnailStore->get('Photos/item-6.jpg'));
        $this->assertSame(100, ThumbnailStore::jpeg($this->project . '/media/Photos/item-6.jpg[0]', 100)->getImageWidth());
    }

    private function picture(string $name, int $width): void
    {
        $image = new \Imagick();
        $image->newImage($width, intdiv($width, 2), 'steelblue');
        $image->setImageFormat('png');
        $image->writeImage($this->project . '/media/Photos/' . $name);
    }
}
