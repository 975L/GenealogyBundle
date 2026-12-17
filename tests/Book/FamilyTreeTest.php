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
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\PersistentCollection;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The tree read once: ancestors by Sosa number, unions and children
#[RequiresPhpExtension('pdo_sqlite')]
class FamilyTreeTest extends BookTestCase
{
    private FamilyTree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tree = FamilyTree::load($this->entityManager);
    }

    // Whether Doctrine has read this collection already
    /**
     * @template T of object
     *
     * @param Collection<int, T> $collection
     */
    private static function initialized(Collection $collection): bool
    {
        self::assertInstanceOf(PersistentCollection::class, $collection);

        return $collection->isInitialized();
    }

    public function testTheAncestorsAreNumberedBySosa(): void
    {
        $ancestors = array_map(static fn (Person $person): string => $person->getXref(), $this->tree->ancestors($this->person($this->tree, 'I1')));

        $this->assertSame([1 => 'I1', 2 => 'I6', 3 => 'I7', 4 => 'I8', 5 => 'I9', 6 => 'I10', 7 => 'I11', 8 => 'I12', 9 => 'I13', 12 => 'I14', 13 => 'I15'], $ancestors);
    }

    public function testUnionsAndChildren(): void
    {
        $louis = $this->person($this->tree, 'I1');

        $this->assertSame('I2', $this->tree->unions($louis)[0]['spouse']?->getXref());
        $this->assertSame(['I3', 'I4'], array_map(static fn (Person $person): string => $person->getXref(), $this->tree->children($louis)));
        $this->assertSame([], $this->tree->unions($this->person($this->tree, 'I3')));
        $this->assertNull($this->tree->get('I999'));
    }

    public function testSomeoneTheirOwnAncestorDoesNotClimbForever(): void
    {
        $grandson = $this->person($this->tree, 'I1');
        $this->person($this->tree, 'I8')->getParentFamily()?->setSpouses($grandson, null);

        $this->assertSame([1], array_keys($this->tree->ancestors($grandson), $grandson, true));
    }

    // A walk reaching the children of a family asks nothing more: they come with the tree
    public function testTheChildrenAreReadWithTheTree(): void
    {
        $this->entityManager->clear();
        $tree = FamilyTree::load($this->entityManager);

        foreach ($tree->families() as $family) {
            $this->assertTrue(self::initialized($family->getChildren()), (string) $family->getXref());
        }
        $this->assertSame(['I3', 'I4'], array_map(static fn (Person $person): string => $person->getXref(), $tree->children($this->person($tree, 'I1'))));
    }

    // The events of the people asked for, of their unions and their places come in before the narration reads them, the others' left alone
    public function testTheEventsOfTheNarratedPeopleAreReadUpFront(): void
    {
        $this->entityManager->clear();
        $tree = FamilyTree::load($this->entityManager);
        $louis = $this->person($tree, 'I1');

        $tree->loadEventsOf([$louis]);

        $this->assertTrue(self::initialized($louis->getEvents()));
        $this->assertTrue(self::initialized($tree->unions($louis)[0]['family']->getEvents()));
        $this->assertFalse(self::initialized($this->person($tree, 'I3')->getEvents()));
        foreach ($louis->getEvents() as $event) {
            $place = $event->getPlace();
            $this->assertTrue(null === $place || !$this->entityManager->isUninitializedObject($place));
        }
    }

    // The children come in their order of birth and the events of a union in theirs, as the mapping orders them
    public function testTheChildrenAndTheUnionEventsKeepTheirOrder(): void
    {
        $this->entityManager->createQuery('UPDATE ' . Person::class . " p SET p.birthYear = 1 WHERE p.xref = 'I4'")->execute();
        $family = $this->tree->unions($this->person($this->tree, 'I1'))[0]['family'];
        $this->entityManager->persist(new Event('DIV')->setFamily($family)->setPosition(-1));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $tree = FamilyTree::load($this->entityManager, true);
        $louis = $this->person($tree, 'I1');

        $this->assertSame(['I4', 'I3'], array_map(static fn (Person $person): string => $person->getXref(), $tree->children($louis)));
        $first = $tree->unions($louis)[0]['family']->getEvents()->first();
        $this->assertInstanceOf(Event::class, $first);
        $this->assertSame('DIV', $first->getKind());
    }
}
