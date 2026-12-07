<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// The folders of the media folder holding documents, their documents, the search by name, the neighbours of a document and its transcription
class DocumentLibraryTest extends TestCase
{
    private string $project;

    private DocumentLibrary $library;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-library-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        foreach (['Records/item-1.jpg', 'Records/item-2.pdf', 'Records/item-2-Copy.jpg', 'Records/script.svg', 'Photos [old]/photo-1.png', 'Thumbnails/Records/item-1.jpg.webp', '.hidden/item-3.jpg'] as $file) {
            $filesystem->dumpFile($this->project . '/media/' . $file, 'content');
        }
        $filesystem->dumpFile($this->project . '/media/Records/item-1.txt', "Transcribed\n");
        $filesystem->dumpFile($this->project . '/media/Records/item-2.txt', 'Shared');
        $filesystem->mkdir($this->project . '/media/Empty');
        $this->library = new DocumentLibrary(new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media']), $this->project));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testTheFoldersHoldingDocuments(): void
    {
        $this->assertSame(['Photos [old]', 'Records'], $this->library->folders());
        $this->assertSame('Records', $this->library->folder('records'));
        $this->assertNull($this->library->folder('..'));
        $this->assertNull($this->library->folder('Thumbnails'));
    }

    public function testTheDocumentsOfAFolderWithoutAnythingElse(): void
    {
        $this->assertSame(['item-1.jpg', 'item-2-Copy.jpg', 'item-2.pdf'], array_map(static fn (\SplFileInfo $file): string => $file->getFilename(), $this->library->files('RECORDS')));
        $this->assertSame([], $this->library->files('../media/Records'));
    }

    public function testTheSearchByAPartOfTheName(): void
    {
        $found = $this->library->search('ITEM-2');
        $this->assertSame(['Records', 'Records'], array_column($found, 'folder'));
        $this->assertCount(1, $this->library->search('photo'));
        $this->assertSame([], $this->library->search('photo', 'records'));
        $this->assertSame([], $this->library->search('  '));
        // Every word, in any order, whatever its accents or case
        $this->assertCount(1, $this->library->search('1 ÎTEM'));
        // The words of a transcription find its document, the second scan sharing it included
        $this->assertSame(['item-2-Copy.jpg', 'item-2.pdf'], array_map(static fn (array $item): string => $item['file']->getFilename(), $this->library->search('shared')));
        // The documents named come before those whose transcription alone holds the words
        new Filesystem()->dumpFile($this->project . '/media/Photos [old]/transcribed-1.png', 'content');
        $this->assertSame(['transcribed-1.png', 'item-1.jpg'], array_map(static fn (array $item): string => $item['file']->getFilename(), $this->library->search('transcribed')));
    }

    public function testTheNeighboursOfADocument(): void
    {
        $neighbours = $this->library->neighbours('records', 'item-2-Copy.jpg');
        $this->assertSame('item-1.jpg', $neighbours['previous']);
        $this->assertSame('item-2.pdf', $neighbours['next']);
        $this->assertSame('item-2-Copy.jpg', $neighbours['current']?->getFilename());
        $this->assertSame(['previous' => null, 'current' => null, 'next' => null], $this->library->neighbours('records', 'script.svg'));
    }

    // A second scan shares the transcription of the first when it has none of its own
    public function testTheTranscriptionWrittenBeside(): void
    {
        $this->assertSame('Transcribed', $this->library->transcription('Records', 'item-1.jpg'));
        $this->assertSame('Shared', $this->library->transcription('Records', 'item-2-Copy.jpg'));
        $this->assertNull($this->library->transcription('Photos [old]', 'photo-1.png'));
        $this->assertNull($this->library->transcription('Unknown', 'item-1.jpg'));
    }
}
