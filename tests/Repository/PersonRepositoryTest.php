<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Repository;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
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

    // An id printed on a paper leads to who it was printed for, though the last import gave it to someone else; the new id of either and a uid lead to them too
    public function testAPrintedIdLeadsToItsPerson(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        [$first, $second] = [TestEntityManager::person($entityManager, 'I1'), TestEntityManager::person($entityManager, 'I8')];
        $first->setXref('I808');
        $second->setXref('I1');
        $entityManager->flush();
        $people = $entityManager->getRepository(Person::class);
        $tree = FamilyTree::load($entityManager, true);

        foreach (['I1' => $first, 'I808' => $first, $first->getUid() => $first, 'I8' => $second, 'I9999' => null] as $id => $person) {
            $this->assertSame($person?->getUid(), PersonRepository::named($people, $id)?->getUid());
            $this->assertSame($person?->getUid(), $tree->named($id)?->getUid());
        }
    }

    // Every person a choice under their name, their birth as far as it is known and their id
    public function testEveryPersonIsAChoice(): void
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager = TestEntityManager::withDemoTree());
        TestEntityManager::person($entityManager, 'I1')->setXref('I808');
        $entityManager->flush();
        $entityManager->clear();

        $choices = new PersonRepository($registry)->choices(EventActs::translator(TestTwig::translator()));

        // Written and sorted as the people themselves, an id kept from a former import included, none of them being loaded
        $this->assertSame([], $entityManager->getUnitOfWork()->getIdentityMap()[Person::class] ?? []);
        $trans = EventActs::translator(TestTwig::translator());
        $expected = [];
        foreach ($entityManager->getRepository(Person::class)->findBy([], ['surname' => \SortDirection::Ascending, 'givenNames' => \SortDirection::Ascending]) as $person) {
            $expected[sprintf('%s (%s)', $person->getFullName(), EventActs::details($person, $trans))] = $person->getUid();
        }
        $this->assertSame($expected, $choices);

        $this->assertSame(TestEntityManager::uidOf($entityManager, 'I8'), $choices['Henri MARTIN (03/04/1921 – 09/10/1999 · I8)'] ?? null);
    }
}
