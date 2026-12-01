<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// A person's close family read off the tree: parents and grandparents, brothers and sisters, unions and their children, grandchildren
class FamilyCircle
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The groups of the circle, each a list of people, empty groups included so that a page names them in a fixed order
    /** @return array{parents: list<Person>, grandparents: list<Person>, siblings: list<Person>, unions: list<array{spouse: ?Person, family: Family}>, children: list<Person>, grandchildren: list<Person>} */
    public function of(Person $person): array
    {
        $parents = self::parents($person);
        $unions = $this->unions($person);
        $children = array_merge([], ...array_map(static fn (array $union): array => array_values($union['family']->getChildren()->toArray()), $unions));

        return [
            'parents' => $parents,
            'grandparents' => array_merge([], ...array_map(self::parents(...), $parents)),
            'siblings' => array_values(array_filter($person->getParentFamily()?->getChildren()->toArray() ?? [], static fn (Person $sibling): bool => $sibling !== $person)),
            'unions' => $unions,
            'children' => $children,
            'grandchildren' => array_merge([], ...array_map($this->childrenOf(...), $children)),
        ];
    }

    /** @return list<Person> */
    private static function parents(Person $person): array
    {
        return array_values(array_filter([$person->getFather(), $person->getMother()]));
    }

    // The unions a person founded, as husband or wife, each with the other spouse, the oldest first
    /** @return list<array{spouse: ?Person, family: Family}> */
    private function unions(Person $person): array
    {
        /** @var list<Family> $families */
        $families = $this->entityManager->createQueryBuilder()
            ->select('f')
            ->from(Family::class, 'f')
            ->where('f.husband = :person OR f.wife = :person')
            ->setParameter('person', $person)
            ->orderBy('f.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return array_map(static fn (Family $family): array => ['spouse' => $family->getSpouseOf($person), 'family' => $family], $families);
    }

    // The children of every union of a person
    /** @return list<Person> */
    private function childrenOf(Person $person): array
    {
        return FamilyTree::childrenOf($this->unions($person));
    }
}
