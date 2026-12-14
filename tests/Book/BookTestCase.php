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
use c975L\GenealogyBundle\Book\BookCover;
use c975L\GenealogyBundle\Book\BookDocuments;
use c975L\GenealogyBundle\Book\BookNarrator;
use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Service\SheetReferences;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use c975L\UiBundle\Repository\SharedBlockRepository;
use c975L\UiBundle\Twig\SharedBlockExtension;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The demo tree stored, and the book's services built on it
abstract class BookTestCase extends TestCase
{
    protected EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    protected function narrator(): BookNarrator
    {
        $translator = TestTwig::translator();

        return new BookNarrator($translator, new GenealogyExtension($translator));
    }

    protected function builder(): BookBuilder
    {
        $mediaFiles = new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none');
        $documents = new BookDocuments($this->entityManager, new ThumbnailStore($mediaFiles, sys_get_temp_dir() . '/genealogy-none/thumbnails'), new DocumentLibrary($mediaFiles, new TranscriptionIndex($this->entityManager)), new SheetReferences($this->entityManager));

        return new BookBuilder($this->entityManager, $this->narrator(), $documents, TestTwig::create(), $this->cover(''), TestTwig::coverSheet($this->entityManager));
    }

    // The cover the shared block would draw, its pictures read from the given public folder
    protected function cover(string $html, string $publicFolder = '/nowhere'): BookCover
    {
        $sharedBlocks = $this->createStub(SharedBlockExtension::class);
        $sharedBlocks->method('renderSharedBlock')->willReturn($html);

        return new BookCover($sharedBlocks, $this->createStub(SharedBlockRepository::class), $publicFolder);
    }

    // The store of the books drawn into the given folder, its fingerprints cached in memory
    protected function bookStore(PdfGeneratorInterface $pdfGenerator, string $folder, ?LockFactory $lockFactory = null, ?TagAwareAdapter $cache = null): BookStore
    {
        return new BookStore($this->entityManager, $this->builder(), $pdfGenerator, $lockFactory ?? new LockFactory(new InMemoryStore()), TestTwig::translator(), $this->cover(''), $cache ?? new TagAwareAdapter(new ArrayAdapter()), $folder, $folder . '/thumbnails');
    }

    protected function person(FamilyTree $tree, string $xref): Person
    {
        $person = $tree->get($xref);
        $this->assertNotNull($person);

        return $person;
    }
}
