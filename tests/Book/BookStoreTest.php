<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\BookBuilder;
use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// A book is drawn once for a fingerprint and served afterwards, the earlier books of the person removed
#[RequiresPhpExtension('pdo_sqlite')]
class BookStoreTest extends BookTestCase
{
    private string $folder;
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    public function testABookIsDrawnOnceThenServed(): void
    {
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->willReturn('%PDF-item-1');
        new Filesystem()->dumpFile($this->folder . '/I1-0123456789abcdef.pdf', 'earlier');
        $store = $this->store($pdfGenerator);

        $book = (string) $store->get('I1');
        $this->assertMatchesRegularExpression('#/I1-[0-9a-f]{16}\.pdf$#', $book);
        $this->assertSame('%PDF-item-1', file_get_contents($book));
        $this->assertFileDoesNotExist($this->folder . '/I1-0123456789abcdef.pdf');

        $this->assertSame($book, $store->get('I1'));
    }

    public function testNoBookForSomeoneUnknown(): void
    {
        $store = $this->store($this->createStub(PdfGeneratorInterface::class));

        $this->assertNull($store->get('I999'));
        $this->assertNull($store->path('I999'));
    }

    // The path is known before the book is drawn, and the day it is drawn goes into the book without changing its name
    public function testThePathIsKnownBeforehandAndTheDayLeftOutOfIt(): void
    {
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->with($this->logicalAnd(
            $this->logicalNot($this->stringContains(BookBuilder::CREATED_ON)),
            $this->stringContains('Livre créé le'),
        ))->willReturn('%PDF-item-1');
        $store = $this->store($pdfGenerator);

        $path = (string) $store->path('I1');
        $this->assertFileDoesNotExist($path);
        $this->assertSame($path, $store->get('I1'));
        $this->assertNull($store->step('I1'));
    }

    // While a drawing runs its step is told, a failed one is marked until forgotten
    public function testTheStepsAndAFailure(): void
    {
        $pdfGenerator = $this->createStub(PdfGeneratorInterface::class);
        $pdfGenerator->method('renderHtml')->willThrowException(new \RuntimeException('item-1'));
        $store = $this->store($pdfGenerator);

        $lock = $this->lockFactory->createLock('c975l-genealogy-book-I1');
        $lock->acquire();
        $this->assertSame('tree', $store->step('I1'));
        $lock->release();

        try {
            $store->get('I1');
            $this->fail('The drawing should have failed.');
        } catch (\RuntimeException) {
        }
        $this->assertSame(BookStore::FAILED, $store->step('I1'));

        $store->forget('I1');
        $this->assertNull($store->step('I1'));
    }

    // A drawing killed before it could say so (time limit, memory) leaves its step behind with nobody drawing: it is a failure, not a drawing to start again
    public function testAnOrphanStepIsAFailure(): void
    {
        $store = $this->store($this->createStub(PdfGeneratorInterface::class));
        new Filesystem()->dumpFile($this->folder . '/I1.step', 'pdf');

        $this->assertSame(BookStore::FAILED, $store->step('I1'));
        $store->forget('I1');
        $this->assertNull($store->step('I1'));
    }

    // A book drawn drops the one ChartStore kept as the last drawn of the person, the others left alone
    public function testABookDrawnDropsTheLastDrawnKept(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $cache->get(BookStore::drawnKey('I1'), static fn (): string => 'earlier');
        $cache->get(BookStore::drawnKey('I2'), static fn (): string => 'other');
        $pdfGenerator = $this->createStub(PdfGeneratorInterface::class);
        $pdfGenerator->method('renderHtml')->willReturn('%PDF-item-1');

        $this->bookStore($pdfGenerator, $this->folder, $this->lockFactory, $cache)->get('I1');

        $this->assertFalse($cache->hasItem(BookStore::drawnKey('I1')));
        $this->assertTrue($cache->hasItem(BookStore::drawnKey('I2')));
    }

    // The fingerprint of a book is kept until an import changes the tree
    public function testThePathIsCachedUntilTheTreeChanges(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $store = $this->bookStore($this->createStub(PdfGeneratorInterface::class), $this->folder, $this->lockFactory, $cache);
        $path = $store->path('I1');
        $this->assertNotNull($path);

        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setName('item-2', 'item-2');
        $this->entityManager->flush();
        $this->assertSame($path, $store->path('I1'));

        $cache->invalidateTags([TreeCacheInvalidator::CACHE_TAG]);
        $this->assertNotSame($path, $store->path('I1'));
    }

    // A reader in another language has a book of their own, its fingerprint never taken from the cache of another one
    public function testThePathIsCachedPerLanguage(): void
    {
        $translator = TestTwig::translator();
        $store = new BookStore($this->entityManager, $this->builder(), $this->createStub(PdfGeneratorInterface::class), $this->lockFactory, $translator, $this->cover(''), new TagAwareAdapter(new ArrayAdapter()), $this->folder, $this->folder . '/thumbnails');
        $path = $store->path('I1');

        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setName('item-2', 'item-2');
        $translator->setLocale('en');
        $this->assertNotSame($path, $store->path('I1'));
    }

    // The fingerprint of the cover is kept until an import changes the tree, its PDF drawn only when asked for
    public function testTheCoverFingerprintIsCachedUntilTheTreeChanges(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->willReturn('%PDF-item-1');
        $store = $this->bookStore($pdfGenerator, $this->folder, $this->lockFactory, $cache);
        $cover = $store->cover('I1');
        $this->assertNotNull($cover);
        $this->assertNull($store->cover('I999'));

        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setName('item-2', 'item-2');
        $this->assertSame($cover['fingerprint'], $store->cover('I1')['fingerprint'] ?? null);
        $this->assertSame('%PDF-item-1', $cover['pdf']());

        $cache->invalidateTags([TreeCacheInvalidator::CACHE_TAG]);
        $this->assertNotSame($cover['fingerprint'], $store->cover('I1')['fingerprint'] ?? null);
    }

    private function store(PdfGeneratorInterface $pdfGenerator): BookStore
    {
        return $this->bookStore($pdfGenerator, $this->folder, $this->lockFactory);
    }
}
