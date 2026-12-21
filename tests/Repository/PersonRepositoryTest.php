<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Repository;

use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

class PersonRepositoryTest extends TestCase
{
    // An id the tree no longer holds stays a choice, so that saving the form keeps it; one already there or none adds nothing
    public function testTheCurrentIdStaysAChoice(): void
    {
        $choices = ['Item 1 (1970, I1)' => 'I1'];

        $this->assertSame(['Item 1 (1970, I1)' => 'I1', 'I0042' => 'I0042'], PersonRepository::withCurrent($choices, 'I0042'));
        $this->assertSame($choices, PersonRepository::withCurrent($choices, 'I1'));
        $this->assertSame($choices, PersonRepository::withCurrent($choices, null));
        $this->assertSame($choices, PersonRepository::withCurrent($choices, ''));
    }

    // Every person a choice under their name, their birth as far as it is known and their id
    public function testEveryPersonIsAChoice(): void
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager = TestEntityManager::withDemoTree());

        $choices = new PersonRepository($registry)->choices(EventActs::translator(TestTwig::translator()));

        $this->assertSame(TestEntityManager::uidOf($entityManager, 'I8'), $choices['Henri MARTIN (03/04/1921 – 09/10/1999 · I8)'] ?? null);
    }
}
