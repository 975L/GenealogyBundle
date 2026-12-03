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

    /** @var array<int, list<array{spouse: ?Person, family: Family}>> */
    private array $unions = [];

    /** @var list<Family> */
    private array $families = [];

    // The tree, with the events of every person and family read in the same queries when asked, for a walk reading their citations
    public static function load(EntityManagerInterface $entityManager, bool $events = false): self
    {
        $tree = new self();
        $query = $entityManager->createQueryBuilder()
            ->select('p', 'f')
            ->from(Person::class, 'p')
            ->leftJoin('p.parentFamily', 'f');
        if ($events) {
            $query->addSelect('e')->leftJoin('p.events', 'e');
        }
        /** @var list<Person> $people */
        $people = $query->getQuery()->getResult();
        foreach ($people as $person) {
            $tree->people[$person->getXref()] = $person;
        }

        $query = $entityManager->createQueryBuilder()
            ->select('f')
            ->from(Family::class, 'f')
            ->orderBy('f.id', \SortDirection::Ascending);
        if ($events) {
            $query->addSelect('e')->leftJoin('f.events', 'e');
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

    public function get(string $xref): ?Person
    {
        return $this->people[$xref] ?? null;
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
