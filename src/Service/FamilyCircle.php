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
        $children = FamilyTree::childrenOf($unions);

        return [
            'parents' => $parents,
            'grandparents' => array_merge([], ...array_map(self::parents(...), $parents)),
            'siblings' => array_values(array_filter($person->getParentFamily()?->getChildren()->toArray() ?? [], static fn (Person $sibling): bool => $sibling !== $person)),
            'unions' => $unions,
            'children' => $children,
            'grandchildren' => $this->childrenOf($children),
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
        return array_map(static fn (Family $family): array => ['spouse' => $family->getSpouseOf($person), 'family' => $family], $this->familiesOf([$person]));
    }

    // The children of the unions of every person, person after person, read in one query rather than two per person
    /**
     * @param list<Person> $people
     *
     * @return list<Person>
     */
    private function childrenOf(array $people): array
    {
        $families = $this->familiesOf($people);
        $children = [];
        foreach ($people as $person) {
            foreach ($families as $family) {
                if ($person === $family->getHusband() || $person === $family->getWife()) {
                    $children[] = array_values($family->getChildren()->toArray());
                }
            }
        }

        return array_merge([], ...$children);
    }

    // The unions founded by these people, the oldest first, read with their spouses and children so that walking them asks nothing more
    /**
     * @param list<Person> $people
     *
     * @return list<Family>
     */
    private function familiesOf(array $people): array
    {
        if ([] === $people) {
            return [];
        }

        /* @var list<Family> */
        return $this->entityManager->createQueryBuilder()
            ->select('f', 'h', 'w', 'c')
            ->from(Family::class, 'f')
            ->leftJoin('f.husband', 'h')
            ->leftJoin('f.wife', 'w')
            ->leftJoin('f.children', 'c')
            ->where('f.husband IN (:people) OR f.wife IN (:people)')
            ->setParameter('people', $people)
            ->orderBy('f.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
