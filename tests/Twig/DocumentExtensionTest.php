<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\DocumentExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The size of a file in the reader's unit and language, and the use of a save told from its format only
#[RequiresPhpExtension('intl')]
class DocumentExtensionTest extends TestCase
{
    /** @return iterable<string, array{int|float|false, string}> */
    public static function sizes(): iterable
    {
        yield 'unreadable' => [false, '0 o'];
        yield 'empty' => [0, '0 o'];
        yield 'bytes' => [1023, '1 023 o'];
        yield 'one decimal' => [1536, '1,5 Ko'];
        yield 'megabytes' => [5 * 1024 ** 2, '5 Mo'];
        yield 'beyond the last unit' => [3 * 1024 ** 5, '3 072 To'];
    }

    #[DataProvider('sizes')]
    public function testTheSizeIsWrittenInTheLargestUnit(int | float | false $bytes, string $expected): void
    {
        $this->assertSame($expected, str_replace(["\u{202F}", "\u{A0}"], ' ', $this->extension()->fileSize($bytes)));
    }

    public function testTheUseOfAKnownFormatIsTold(): void
    {
        $this->assertStringContainsString('GEDCOM', (string) $this->extension()->exportUse(new \SplFileInfo('/tmp/item-1.GED')));
    }

    public function testAnUnknownFormatHasNoUse(): void
    {
        $this->assertNull($this->extension()->exportUse(new \SplFileInfo('/tmp/item-1.zip')));
    }

    public function testTheFoldersAreThoseOfTheLibrary(): void
    {
        $library = $this->createStub(DocumentLibrary::class);
        $library->method('children')->willReturn(['Records', 'catalog']);

        $this->assertSame(['Records', 'catalog'], $this->extension($library)->folders());
    }

    // A folder goes by its own name, those above it told by the trail leading to it
    public function testTheNameAndTheTrailOfAFolder(): void
    {
        $extension = $this->extension();

        $this->assertSame('1900', $extension->folderName('Export/Records/1900'));
        $this->assertSame('Hors dossier', $extension->folderName('-'));
        $this->assertSame(['Export', 'Export/Records', 'Export/Records/1900'], $extension->trail('Export/Records/1900'));
        $this->assertSame(['-'], $extension->trail('-'));
        $this->assertSame('item-1.jpg', $extension->path('-', 'item-1.jpg'));
    }

    private function extension(?DocumentLibrary $library = null): DocumentExtension
    {
        return new DocumentExtension($this->createStub(MediaFiles::class), TestTwig::translator(), $library ?? $this->createStub(DocumentLibrary::class));
    }
}
