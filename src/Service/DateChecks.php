<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// Impossible GEDCOM dates by year (death before birth, too long lives, odd parent ages), to fix in the software then reimport
class DateChecks
{
    // The dates to check, each named by a translation key of its own (chart.reliability_issue_*)
    public const array ISSUES = ['death_before_birth', 'too_old', 'parent_too_young', 'mother_too_old', 'born_after_death', 'married_before_birth', 'married_after_death'];

    // The youngest a parent may be at a child's birth before the dates are doubted
    public const int YOUNGEST_PARENT = 14;

    // The oldest a mother may be at a child's birth
    public const int OLDEST_MOTHER = 55;

    // The longest life before the dates are doubted
    public const int LONGEST_LIFE = 110;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Every date to check of the tree, by the name of the person it is about, each with the other person it is read beside (the child, the spouse) and the age or year it gives
    /** @return list<array{person: Person, issue: string, parameters: array<string, int>, other: ?Person}> */
    public function all(): array
    {
        $found = array_filter($this->found(), static fn (array $one): bool => [] !== $one['issues']);
        $people = $this->people(array_filter([...array_column($found, 'person'), ...array_column($found, 'other')]));

        $issues = [];
        foreach ($found as $one) {
            foreach ($one['issues'] as $issue => $parameters) {
                $issues[] = ['person' => $people[$one['person']], 'issue' => $issue, 'parameters' => $parameters, 'other' => null === $one['other'] ? null : $people[$one['other']]];
            }
        }
        usort($issues, static fn (array $one, array $other): int => [$one['person']->getSurname(), $one['person']->getGivenNames(), $one['person']->getId()] <=> [$other['person']->getSurname(), $other['person']->getGivenNames(), $other['person']->getId()]);

        return $issues;
    }

    // The dates of a person that cannot be right on their own
    /** @return array<string, array<string, int>> */
    public static function ofPerson(Person $person): array
    {
        return self::ofLife($person->getBirthYear(), $person->getDeathYear());
    }

    // The dates of a parent that cannot be right beside the birth of their child
    /** @return array<string, array<string, int>> */
    public static function ofParent(Person $parent, bool $mother, int $childBirth): array
    {
        return self::ofParenthood($parent->getBirthYear(), $parent->getDeathYear(), $mother, $childBirth);
    }

    // The dates of a spouse that cannot be right beside the year of their union
    /** @return array<string, array<string, int>> */
    public static function ofSpouse(Person $spouse, int $union): array
    {
        return self::ofUnion($spouse->getBirthYear(), $spouse->getDeathYear(), $union);
    }

    // What the years of everyone give, read as plain columns: a tree of thousands of people builds no entity
    /** @return list<array{person: int, issues: array<string, array<string, int>>, other: ?int}> */
    private function found(): array
    {
        $years = [];
        $children = [];
        $found = [];
        foreach ($this->years() as ['id' => $id, 'birth' => $birth, 'death' => $death, 'parents' => $parents]) {
            $years[$id] = [$birth, $death];
            $found[] = ['person' => $id, 'issues' => self::ofLife($birth, $death), 'other' => null];
            if (null !== $birth && null !== $parents) {
                $children[(int) $parents][$id] = $birth;
            }
        }

        $unions = $this->unions();
        foreach ($this->couples() as ['id' => $family, 'husband' => $husband, 'wife' => $wife]) {
            $spouses = array_filter(['husband' => (int) $husband, 'wife' => (int) $wife]);
            foreach ($children[$family] ?? [] as $child => $birth) {
                foreach ($spouses as $role => $parent) {
                    $found[] = ['person' => $parent, 'issues' => self::ofParenthood(...$years[$parent], mother: 'wife' === $role, childBirth: $birth), 'other' => $child];
                }
            }
            foreach (isset($unions[$family]) ? $spouses : [] as $role => $spouse) {
                $found[] = ['person' => $spouse, 'issues' => self::ofUnion(...$years[$spouse], union: $unions[$family]), 'other' => $spouses['wife' === $role ? 'husband' : 'wife'] ?? null];
            }
        }

        return $found;
    }

    // The years of everyone with the family they were born in, the children of a family following each other by birth
    /** @return list<array{id: int, birth: ?int, death: ?int, parents: int|string|null}> */
    private function years(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('p.id', 'p.birthYear AS birth', 'p.deathYear AS death', 'IDENTITY(p.parentFamily) AS parents')
            ->from(Person::class, 'p')
            ->orderBy('p.birthYear', \SortDirection::Ascending)
            ->addOrderBy('p.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();
    }

    // The two spouses of every family
    /** @return list<array{id: int, husband: int|string|null, wife: int|string|null}> */
    private function couples(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('f.id', 'IDENTITY(f.husband) AS husband', 'IDENTITY(f.wife) AS wife')
            ->from(Family::class, 'f')
            ->orderBy('f.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();
    }

    // The year of the first marriage written in each family, null when that one has no year
    /** @return array<int, ?int> */
    private function unions(): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(e.family) AS family', 'e.year')
            ->from(Event::class, 'e')
            ->where("e.kind = 'MARR'")
            ->andWhere('e.family IS NOT NULL')
            ->orderBy('e.position', \SortDirection::Ascending)
            ->addOrderBy('e.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $unions = [];
        foreach ($rows as $row) {
            $unions += [(int) $row['family'] => $row['year']];
        }

        return $unions;
    }

    // The people named by an issue, by id, the only ones read whole
    /**
     * @param int[] $ids
     *
     * @return array<int, Person>
     */
    private function people(array $ids): array
    {
        return [] === $ids ? [] : $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Person::class, 'p', 'p.id')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_values(array_unique($ids)))
            ->getQuery()
            ->getResult();
    }

    // A life ending before it starts, or lasting too long
    /** @return array<string, array<string, int>> */
    private static function ofLife(?int $birth, ?int $death): array
    {
        if (null === $birth || null === $death) {
            return [];
        }
        if ($death < $birth) {
            return ['death_before_birth' => []];
        }

        return $death - $birth > self::LONGEST_LIFE ? ['too_old' => ['%age%' => $death - $birth]] : [];
    }

    // The years of a parent beside the birth of their child, a father being allowed to die up to a year before it
    /** @return array<string, array<string, int>> */
    private static function ofParenthood(?int $birth, ?int $death, bool $mother, int $childBirth): array
    {
        $issues = [];
        if (null !== $birth && $childBirth - $birth < self::YOUNGEST_PARENT) {
            $issues['parent_too_young'] = ['%age%' => $childBirth - $birth];
        } elseif (null !== $birth && $mother && $childBirth - $birth > self::OLDEST_MOTHER) {
            $issues['mother_too_old'] = ['%age%' => $childBirth - $birth];
        }
        if (null !== $death && $childBirth > $death + ($mother ? 0 : 1)) {
            $issues['born_after_death'] = ['%year%' => $death];
        }

        return $issues;
    }

    // The years of a spouse beside the year of their union
    /** @return array<string, array<string, int>> */
    private static function ofUnion(?int $birth, ?int $death, int $union): array
    {
        if (null !== $birth && $union < $birth) {
            return ['married_before_birth' => ['%year%' => $union]];
        }

        return null !== $death && $union > $death ? ['married_after_death' => ['%year%' => $union]] : [];
    }
}
