<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Command;

use c975L\GenealogyBundle\Command\ThumbnailsCommand;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

// The command draws the thumbnails of the media stored and of the documents of the folder, and removes the others
#[RequiresPhpExtension('imagick')]
#[RequiresPhpExtension('pdo_sqlite')]
class ThumbnailsCommandTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-command-' . bin2hex(random_bytes(4));
        new Filesystem()->mkdir([$this->project . '/private/medias/genealogy/medias/Photos', $this->project . '/thumbnails']);
        $image = new \Imagick();
        $image->newImage(200, 100, 'steelblue');
        $image->setImageFormat('png');
        $image->writeImage($this->project . '/private/medias/genealogy/medias/Photos/item-1.png');
        $image->writeImage($this->project . '/private/medias/genealogy/medias/Photos/item-2.png');
        $image->writeImage($this->project . '/private/medias/genealogy/medias/item-3.png');
        touch($this->project . '/thumbnails/unused.jpg');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testThumbnailsAreDrawnAndTheUnusedOnesRemoved(): void
    {
        $entityManager = TestEntityManager::create();
        $entityManager->persist(new Media('O1')->setPath('Photos/item-1.png'));
        $entityManager->persist(new Media('O2')->setPath('Divers/notes.txt'));
        $entityManager->flush();
        $mediaFiles = new MediaFiles(new TestConfig(), $this->project);
        $thumbnailStore = new ThumbnailStore($mediaFiles, new TestFolders(['thumbnails' => $this->project . '/thumbnails']));
        $tester = new CommandTester(new ThumbnailsCommand($entityManager, $thumbnailStore, new DocumentLibrary($mediaFiles)));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('3 thumbnails ready, 1 unused removed.', $tester->getDisplay());
        $this->assertFileDoesNotExist($this->project . '/thumbnails/unused.jpg');
        $this->assertCount(3, glob($this->project . '/thumbnails/*.webp') ?: []);
    }
}
