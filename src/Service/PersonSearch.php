<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// Finds people by their names, the other ones included, or id: every word has to be found, in any order and whatever its accents or case, "jeanne duhil" finding "DUHIL Jeanne"
class PersonSearch
{
    public const int LIMIT = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<Person> */
    public function search(string $query, int $limit = self::LIMIT): array
    {
        $terms = SearchText::terms($query);
        if ([] === $terms) {
            return [];
        }

        // The whole tree read in name order: a family tree holds a few thousand people at most, and the accents are only taken off in PHP
        /** @var list<Person> $people */
        $people = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Person::class, 'p')
            ->orderBy('p.surname', \SortDirection::Ascending)
            ->addOrderBy('p.givenNames', \SortDirection::Ascending)
            ->addOrderBy('p.birthYear', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $found = [];
        foreach ($people as $person) {
            $others = array_map(static fn (array $name): string => $name['surname'] . ' ' . $name['givenNames'], $person->getOtherNames());
            if (SearchText::matches(implode(' ', [$person->getSurname(), $person->getGivenNames(), $person->getXref(), $person->getReference(), ...$others]), $terms)) {
                $found[] = $person;
                if (\count($found) >= $limit) {
                    break;
                }
            }
        }

        return $found;
    }
}
