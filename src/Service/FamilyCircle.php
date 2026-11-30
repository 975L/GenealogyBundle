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
use Psr\Clock\ClockInterface;

// A person's close family read off the tree: parents and grandparents, brothers and sisters, unions and their children, grandchildren, and the coming birthdays among the living ones
class FamilyCircle
{
    // Birthdays shown, the nearest first
    public const int BIRTHDAYS = 6;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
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

    // The coming birthdays of the living people of the circle, the person's own included, with the age they turn
    /** @return list<array{person: Person, group: string, date: \DateTimeImmutable, age: int}> */
    public function birthdays(Person $person): array
    {
        $today = \DateTimeImmutable::createFromInterface($this->clock->now())->setTime(0, 0);
        $birthdays = [];
        foreach (['self' => [$person], ...$this->members($person)] as $group => $people) {
            foreach ($people as $member) {
                $birthday = self::nextBirthday($member, $today);
                if (null !== $birthday) {
                    $birthdays[] = ['person' => $member, 'group' => $group, ...$birthday];
                }
            }
        }

        usort($birthdays, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return \array_slice($birthdays, 0, self::BIRTHDAYS);
    }

    // The circle as lists of people, the spouses taken out of their unions
    /** @return array<string, list<Person>> */
    private function members(Person $person): array
    {
        $circle = $this->of($person);
        $circle['spouses'] = array_values(array_filter(array_map(static fn (array $union): ?Person => $union['spouse'], $circle['unions'])));
        unset($circle['unions']);

        return $circle;
    }

    // The next day a living person with a known birth day turns a year older, and the age then reached
    /** @return array{date: \DateTimeImmutable, age: int}|null */
    private static function nextBirthday(Person $person, \DateTimeImmutable $today): ?array
    {
        $birth = $person->getEvent('BIRT');
        if ($person->isDeceased() || null === $birth || null === $birth->getMonth() || null === $birth->getDay() || null === $birth->getYear()) {
            return null;
        }

        // A birthday on 29 February falls on 1 March the years without one, as PHP rolls it over, and the next year is set afresh so that a leap one gets its 29th back
        $date = $today->setDate((int) $today->format('Y'), $birth->getMonth(), $birth->getDay());
        if ($date < $today) {
            $date = $today->setDate((int) $today->format('Y') + 1, $birth->getMonth(), $birth->getDay());
        }

        return ['date' => $date, 'age' => (int) $date->format('Y') - $birth->getYear()];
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
