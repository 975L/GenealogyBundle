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
use Symfony\Component\String\UnicodeString;

// The surnames of the tree, grouped by their first letter, and the people bearing one
class SurnameIndex
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Every surname with how many bear it, under its first letter without accent, both in alphabetical order
    /** @return array<string, list<array{surname: string, count: int}>> */
    public function letters(): array
    {
        /** @var list<array{surname: string, people: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.surname AS surname', 'COUNT(p.id) AS people')
            ->from(Person::class, 'p')
            ->where("p.surname <> ''")
            ->groupBy('p.surname')
            ->getQuery()
            ->getResult();
        usort($rows, static fn (array $a, array $b): int => strcmp(self::sortable($a['surname']), self::sortable($b['surname'])));

        $letters = [];
        foreach ($rows as $row) {
            $letter = strtoupper(substr(self::sortable($row['surname']), 0, 1));
            $letters[ctype_alpha($letter) ? $letter : '#'][] = ['surname' => $row['surname'], 'count' => (int) $row['people']];
        }

        return $letters;
    }

    // The people bearing a surname, by given names whatever the accents, then birth
    /** @return list<Person> */
    public function people(string $surname): array
    {
        /** @var list<Person> $people */
        $people = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Person::class, 'p')
            ->where('p.surname = :surname')
            ->setParameter('surname', $surname)
            ->getQuery()
            ->getResult();
        usort($people, static fn (Person $a, Person $b): int => [self::sortable($a->getGivenNames()), $a->getBirthYear()] <=> [self::sortable($b->getGivenNames()), $b->getBirthYear()]);

        return $people;
    }

    private static function sortable(string $text): string
    {
        return new UnicodeString($text)->ascii()->lower()->toString();
    }
}
