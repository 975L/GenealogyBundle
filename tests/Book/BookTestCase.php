<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\TestCase;

// The demo tree stored, its people read by their id
abstract class BookTestCase extends TestCase
{
    protected EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    protected function person(FamilyTree $tree, string $xref): Person
    {
        $person = $tree->get($xref);
        $this->assertNotNull($person);

        return $person;
    }

    // The uid of the person or union holding this id in the demo tree, the id itself when nobody holds it
    protected function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }
}
