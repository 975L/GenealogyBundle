<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// The whole tree in memory, read in two queries, so that walking a person's ancestors and descendants asks the database nothing more
final class FamilyTree
{
    /** @var array<string, Person> */
    private array $people = [];

    /** @var array<string, Person> */
    private array $uids = [];

    /** @var array<int, list<array{spouse: ?Person, family: Family}>> */
    private array $unions = [];

    /** @var list<Family> */
    private array $families = [];

    private ?EntityManagerInterface $entityManager = null;

    // The tree, with the events of every person and family read in the same queries when asked, for a walk reading their citations
    public static function load(EntityManagerInterface $entityManager, bool $events = false): self
    {
        $tree = new self();
        $tree->entityManager = $entityManager;
        $query = $entityManager->createQueryBuilder()
            ->select('p', 'f')
            ->from(Person::class, 'p')
            ->leftJoin('p.parentFamily', 'f');
        if ($events) {
            $query->addSelect('e', 'ep')->leftJoin('p.events', 'e')->leftJoin('e.place', 'ep');
        }
        /** @var list<Person> $people */
        $people = $query->getQuery()->getResult();
        foreach ($people as $person) {
            $tree->people[$person->getXref()] = $person;
            $tree->uids[$person->getUid()] = $person;
        }

        // The children read with their family, in the order the mapping gives them, the people being already in memory
        $query = $entityManager->createQueryBuilder()
            ->select('f', 'c')
            ->from(Family::class, 'f')
            ->leftJoin('f.children', 'c')
            ->orderBy('f.id', \SortDirection::Ascending);
        if ($events) {
            $query->addSelect('e', 'ep')->leftJoin('f.events', 'e')->leftJoin('e.place', 'ep');
        }
        /** @var list<Family> $families */
        $families = $query->getQuery()->getResult();
        $tree->families = $families;
        foreach ($families as $family) {
            foreach ([$family->getHusband(), $family->getWife()] as $spouse) {
                if (null !== $spouse) {
                    $tree->unions[spl_object_id($spouse)][] = ['spouse' => $family->getSpouseOf($spouse), 'family' => $family];
                }
            }
        }

        return $tree;
    }

    // The events of these people and of the unions they founded, with their places, read in two queries rather than one per person, family and place as a walk reaches them
    /**
     * @param list<Person> $people
     */
    public function loadEventsOf(array $people): void
    {
        if ([] === $people || null === $this->entityManager) {
            return;
        }

        $families = [];
        foreach ($people as $person) {
            foreach ($this->unions($person) as $union) {
                $families[spl_object_id($union['family'])] = $union['family'];
            }
        }

        foreach ([Person::class => $people, Family::class => array_values($families)] as $class => $owners) {
            if ([] !== $owners) {
                $this->entityManager->createQueryBuilder()
                    ->select('o', 'e', 'ep')
                    ->from($class, 'o')
                    ->leftJoin('o.events', 'e')
                    ->leftJoin('e.place', 'ep')
                    ->where('o IN (:owners)')
                    ->setParameter('owners', $owners)
                    ->getQuery()
                    ->getResult();
            }
        }
    }

    // The person of this uid, or of this id in the file for a caller still holding one
    public function get(string $id): ?Person
    {
        return $this->uids[$id] ?? $this->people[$id] ?? null;
    }

    // The person of this uid, or of an id printed on a paper, the one of the last import otherwise
    public function named(string $id): ?Person
    {
        return array_find($this->people, static fn (Person $person): bool => $id === $person->getReference()) ?? $this->get($id);
    }

    // Every person of the tree
    /** @return list<Person> */
    public function people(): array
    {
        return array_values($this->people);
    }

    // Every family of the tree, in the order of the file
    /** @return list<Family> */
    public function families(): array
    {
        return $this->families;
    }

    // The unions a person founded, as husband or wife, each with the other spouse, in the order of the file
    /** @return list<array{spouse: ?Person, family: Family}> */
    public function unions(Person $person): array
    {
        return $this->unions[spl_object_id($person)] ?? [];
    }

    // The children of every union of a person
    /** @return list<Person> */
    public function children(Person $person): array
    {
        return self::childrenOf($this->unions($person));
    }

    // The children of these unions, union after union
    /**
     * @param list<array{spouse: ?Person, family: Family}> $unions
     *
     * @return list<Person>
     */
    public static function childrenOf(array $unions): array
    {
        return array_merge([], ...array_map(static fn (array $union): array => array_values($union['family']->getChildren()->toArray()), $unions));
    }

    // The ancestors by Sosa number, the person being 1, their father 2 and their mother 3, generation after generation
    /** @return array<int, Person> */
    public function ancestors(Person $person): array
    {
        return AncestorTree::of($person)->people;
    }
}
