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
use c975L\GenealogyBundle\Book\BookNarrator;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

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
        $thumbnailStore = new ThumbnailStore(new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none'), sys_get_temp_dir() . '/genealogy-none/thumbnails');

        return new BookBuilder($this->entityManager, $this->narrator(), $thumbnailStore, TestTwig::create());
    }

    protected function person(FamilyTree $tree, string $xref): Person
    {
        $person = $tree->get($xref);
        $this->assertNotNull($person);

        return $person;
    }
}
