<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// A book is drawn once for a fingerprint and served afterwards, the earlier books of the person removed
#[RequiresPhpExtension('pdo_sqlite')]
class BookStoreTest extends BookTestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    public function testABookIsDrawnOnceThenServed(): void
    {
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->willReturn('%PDF-item-1');
        new Filesystem()->dumpFile($this->folder . '/I1-earlier.pdf', 'earlier');
        $store = $this->store($pdfGenerator);

        $book = (string) $store->get('I1');
        $this->assertMatchesRegularExpression('#/I1-[0-9a-f]{16}\.pdf$#', $book);
        $this->assertSame('%PDF-item-1', file_get_contents($book));
        $this->assertFileDoesNotExist($this->folder . '/I1-earlier.pdf');

        $this->assertSame($book, $store->get('I1'));
    }

    public function testNoBookForSomeoneUnknown(): void
    {
        $this->assertNull($this->store($this->createStub(PdfGeneratorInterface::class))->get('I999'));
    }

    private function store(PdfGeneratorInterface $pdfGenerator): BookStore
    {
        return new BookStore($this->entityManager, $this->builder(), $pdfGenerator, new LockFactory(new InMemoryStore()), $this->folder, $this->folder . '/thumbnails');
    }
}
