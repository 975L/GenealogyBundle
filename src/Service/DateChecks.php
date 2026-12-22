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
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// The dates of the tree that cannot be right, read by year from the GEDCOM: a death before the birth, a life too long, a parent too young or a mother too old at a birth, a child born after the death of a parent, a union before the birth or after the death of a spouse. Each is fixed in the genealogy software, then a new import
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
        $tree = FamilyTree::load($this->entityManager, true);
        $issues = [];
        foreach ($tree->people() as $person) {
            $issues = [...$issues, ...self::listed($person, self::ofPerson($person), null)];
        }
        foreach ($tree->families() as $family) {
            $spouses = array_filter([[$family->getHusband(), false], [$family->getWife(), true]], static fn (array $spouse): bool => null !== $spouse[0]);
            foreach ($family->getChildren() as $child) {
                $birth = $child->getBirthYear();
                foreach (null !== $birth ? $spouses : [] as [$parent, $mother]) {
                    $issues = [...$issues, ...self::listed($parent, self::ofParent($parent, $mother, $birth), $child)];
                }
            }
            $union = $family->getEvent('MARR')?->getYear();
            foreach (null !== $union ? $spouses : [] as [$spouse]) {
                $issues = [...$issues, ...self::listed($spouse, self::ofSpouse($spouse, $union), $family->getSpouseOf($spouse))];
            }
        }
        usort($issues, static fn (array $one, array $other): int => [$one['person']->getSurname(), $one['person']->getGivenNames(), $one['person']->getId()] <=> [$other['person']->getSurname(), $other['person']->getGivenNames(), $other['person']->getId()]);

        return $issues;
    }

    // The dates of a person that cannot be right on their own
    /** @return array<string, array<string, int>> */
    public static function ofPerson(Person $person): array
    {
        $birth = $person->getBirthYear();
        $death = $person->getDeathYear();
        if (null === $birth || null === $death) {
            return [];
        }
        if ($death < $birth) {
            return ['death_before_birth' => []];
        }

        return $death - $birth > self::LONGEST_LIFE ? ['too_old' => ['%age%' => $death - $birth]] : [];
    }

    // The dates of a parent that cannot be right beside the birth of their child, a father being allowed to die up to a year before it
    /** @return array<string, array<string, int>> */
    public static function ofParent(Person $parent, bool $mother, int $childBirth): array
    {
        $birth = $parent->getBirthYear();
        $death = $parent->getDeathYear();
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

    // The dates of a spouse that cannot be right beside the year of their union
    /** @return array<string, array<string, int>> */
    public static function ofSpouse(Person $spouse, int $union): array
    {
        $birth = $spouse->getBirthYear();
        $death = $spouse->getDeathYear();
        if (null !== $birth && $union < $birth) {
            return ['married_before_birth' => ['%year%' => $union]];
        }

        return null !== $death && $union > $death ? ['married_after_death' => ['%year%' => $union]] : [];
    }

    // The issues of a person as the list gives them
    /**
     * @param array<string, array<string, int>> $issues
     *
     * @return list<array{person: Person, issue: string, parameters: array<string, int>, other: ?Person}>
     */
    private static function listed(Person $person, array $issues, ?Person $other): array
    {
        $listed = [];
        foreach ($issues as $issue => $parameters) {
            $listed[] = ['person' => $person, 'issue' => $issue, 'parameters' => $parameters, 'other' => $other];
        }

        return $listed;
    }
}
