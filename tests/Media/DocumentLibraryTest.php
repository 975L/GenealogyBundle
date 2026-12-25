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

// The folders of the media folder holding documents, their documents, the search by name, a document of a folder and its transcription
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

    // Every document is reached from the first folders down, whatever its depth, those outside any folder included
    public function testTheFoldersAtAnyDepth(): void
    {
        foreach (['item-7.jpg', '._item-7.jpg', 'Export/Records/1900/item-8.jpg', 'Export/Records/1900/item-8.txt', 'Export/.cache/item-9.jpg', 'Export/Thumbnails/Records/1900/item-8.jpg.webp', 'Records/item-1.pdf.jpg'] as $file) {
            new Filesystem()->dumpFile($this->project . '/media/' . $file, 'Deep');
        }

        $this->assertSame(['Export/Records/1900', 'Photos [old]', 'Records', '-'], $this->library->folders());
        $this->assertSame(['Export', 'Photos [old]', 'Records', '-'], $this->library->children());
        $this->assertSame(['Export/Records'], $this->library->children('export'));
        $this->assertSame(['Export/Records/1900'], $this->library->children('Export/Records'));
        $this->assertSame([], $this->library->children('Export/Records/1900'));
        $this->assertSame([], $this->library->children('-'));
        $this->assertSame([], $this->library->children('unknown'));
        $this->assertSame('Export/Records', $this->library->folder('EXPORT/records'));
        $this->assertSame([], $this->library->files('Export'));

        $this->assertSame(['item-7.jpg'], array_map(static fn (\SplFileInfo $file): string => $file->getFilename(), $this->library->files('-')));
        $this->assertSame('item-8.jpg', $this->library->file('export/records/1900', 'item-8.jpg')?->getFilename());
        $this->assertSame('Deep', $this->library->transcriptionOf('Export/Records/1900/item-8.jpg'));
        // The scan kept as a picture of a PDF is a document, no thumbnail
        $this->assertNotNull($this->library->file('Records', 'item-1.pdf.jpg'));

        // The search of a folder goes through those under it
        $this->assertSame(['Export/Records/1900'], array_column($this->library->search('item', 'export'), 'folder'));
        $this->assertSame(['-'], array_column($this->library->search('item', '-'), 'folder'));
        $this->assertSame([], $this->library->search('item', 'unknown'));
    }

    // An accented folder is read in any case, and two folders told apart by their case alone each keep their documents
    public function testTheCaseOfAFolder(): void
    {
        foreach (['Été/item-1.jpg', 'records/item-9.jpg'] as $file) {
            new Filesystem()->dumpFile($this->project . '/media/' . $file, 'content');
        }

        $this->assertSame('Été', $this->library->folder('été'));
        $this->assertNotNull($this->library->file('records', 'item-9.jpg'));
        $this->assertNotNull($this->library->file('Records', 'item-1.jpg'));
    }

    // A path is a folder and a name, none for a file the documents do not list
    public function testThePathOfADocument(): void
    {
        foreach (['item-1.jpg' => '-', 'Export/Records/item-1.PDF' => 'Export/Records'] as $path => $folder) {
            $document = DocumentLibrary::split($path);
            $this->assertSame($folder, $document['folder'] ?? null);
            $this->assertSame($path, DocumentLibrary::path($folder, $document['name'] ?? ''));
        }
        foreach (['Records/item-1.svg', '.cache/item-1.jpg', 'Records/.item-1.jpg', ''] as $path) {
            $this->assertNull(DocumentLibrary::split($path));
        }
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

    // A document found in its folder, none for a file the folder does not list
    public function testTheFileOfADocument(): void
    {
        $this->assertSame('item-2-Copy.jpg', $this->library->file('records', 'item-2-Copy.jpg')?->getFilename());
        $this->assertNull($this->library->file('records', 'script.svg'));
        $this->assertNull($this->library->file('unknown', 'item-1.jpg'));
    }

    // A name printed before the document was kept in another format opens the one that remains, its ids included, the exact name always first
    public function testTheFileOfADocumentKeptInAnotherFormat(): void
    {
        new Filesystem()->dumpFile($this->project . '/media/Records/item-4-I1-I2.jpg', 'content');

        $this->assertSame('item-1.jpg', $this->library->file('records', 'item-1.pdf')?->getFilename());
        $this->assertSame('item-4-I1-I2.jpg', $this->library->file('records', 'item-4-I1-I2.pdf')?->getFilename());
        $this->assertSame('item-4-I1-I2.jpg', $this->library->file('records', 'item-4.pdf')?->getFilename());
        $this->assertSame('item-2.pdf', $this->library->file('records', 'item-2.pdf')?->getFilename());
        $this->assertNull($this->library->file('records', 'item-9.pdf'));
        $this->assertNull($this->library->file('records', 'item-1.txt'));

        new Filesystem()->dumpFile($this->project . '/media/Records/item-5.JPG', 'content');
        $this->assertSame('item-5.JPG', $this->library->file('records', 'item-5.pdf')?->getFilename());
    }

    // A second scan shares the transcription of the first when it has none of its own
    public function testTheTranscriptionWrittenBeside(): void
    {
        $this->assertSame('Transcribed', $this->library->transcription('Records', 'item-1.jpg'));
        $this->assertSame('Shared', $this->library->transcription('Records', 'item-2-Copy.jpg'));
        // The ids closing a name stay last, the part of a second scan standing before them
        new Filesystem()->dumpFile($this->project . '/media/Records/item-3-I1-I2.txt', 'Of two people');
        new Filesystem()->dumpFile($this->project . '/media/Records/item-3-I1-I2.jpg', 'content');
        $this->assertSame('item-3-I1-I2.jpg', $this->library->file('Records', 'item-3.jpg')?->getFilename());
        $this->assertNull($this->library->file('Records', 'item-9.jpg'));
        $this->assertSame('Of two people', $this->library->transcription('Records', 'item-3-I1-I2.pdf'));
        $this->assertSame('Of two people', $this->library->transcription('Records', 'item-3-Verso-I1-I2.jpg'));
        $this->assertNull($this->library->transcription('Records', 'item-3-Verso-I1-I9.jpg'));
        $this->assertNull($this->library->transcription('Photos [old]', 'photo-1.png'));
        $this->assertNull($this->library->transcription('Unknown', 'item-1.jpg'));
    }

    // A text saved in the encoding of an older Windows is read in UTF-8, one already in it left as it is
    public function testTheTranscriptionInAnotherEncoding(): void
    {
        new Filesystem()->dumpFile($this->project . '/media/Records/item-1.txt', "N\xE9 le 1er \x9Cuvre");
        $this->assertSame('Né le 1er œuvre', $this->library->transcription('Records', 'item-1.jpg'));

        new Filesystem()->dumpFile($this->project . '/media/Records/item-1.txt', "\xFF\xFE" . mb_convert_encoding('Né le 1er œuvre', 'UTF-16LE', 'UTF-8'));
        $this->assertSame('Né le 1er œuvre', $this->library->transcription('Records', 'item-1.jpg'));

        new Filesystem()->dumpFile($this->project . '/media/Records/item-1.txt', 'Né le 1er œuvre');
        $this->assertSame('Né le 1er œuvre', $this->library->transcription('Records', 'item-1.jpg'));
    }
}
