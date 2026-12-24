<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Repository;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Person> */
class PersonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Person::class);
    }

    // A person by their id in the genealogy software
    public function findOneByXref(string $xref): ?Person
    {
        return $this->findOneBy(['xref' => $xref]);
    }

    // The person of this uid, or of this id in the file for a link or an agent still giving one
    public function findOneByUidOrXref(string $id): ?Person
    {
        return self::named($this, $id);
    }

    // The same from any repository of people: an id printed on a paper first (Person::getReference()), the one of the last import otherwise
    /** @param EntityRepository<Person> $people */
    public static function named(EntityRepository $people, string $id): ?Person
    {
        return Person::isUid($id) ? $people->findOneBy(['uid' => $id]) : $people->findOneBy(['reference' => $id]) ?? $people->findOneBy(['xref' => $id]);
    }

    // Every person as a choice, written as everywhere else from the columns its label needs, "Louis MARTIN (31/01/1970 – 2044 · I0001)" => its uid, $trans writing the qualifiers of the dates, by surname then given names
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     *
     * @return array<string, string>
     */
    public function choices(\Closure $trans): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.uid', 'p.xref', 'p.reference', 'p.givenNames', 'p.surname', 'p.birthDate', 'p.deathDate', 'p.birthYear', 'p.deathYear')
            ->orderBy('p.surname', \SortDirection::Ascending)
            ->addOrderBy('p.givenNames', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $choices = [];
        foreach ($rows as $row) {
            // A person Doctrine never manages, only there to be written by the same rules as any other
            $person = new Person($row['xref'])
                ->setReference($row['reference'])
                ->setName($row['givenNames'], $row['surname'])
                ->setLifeDates($row['birthDate'], $row['deathDate'])
                ->setLifeSpan($row['birthYear'], $row['deathYear'], false);
            $choices[sprintf('%s (%s)', $person->getFullName(), EventActs::details($person, $trans))] = $row['uid'];
        }

        return $choices;
    }

    // The choices with the id an entity already holds, shown alone when the tree no longer has that person: an edit saved untouched keeps it rather than clearing it
    /**
     * @param array<string, string> $choices
     *
     * @return array<string, string>
     */
    public static function withCurrent(array $choices, ?string $xref): array
    {
        if (null !== $xref && '' !== $xref && !\in_array($xref, $choices, true)) {
            $choices[$xref] = $xref;
        }

        return $choices;
    }
}
