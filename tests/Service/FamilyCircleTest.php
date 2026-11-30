<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[RequiresPhpExtension('pdo_sqlite')]
class FamilyCircleTest extends TestCase
{
    private EntityManager $entityManager;

    private FamilyCircle $familyCircle;

    // The demo tree, a fictional family over four generations, on 30 November 2026
    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->familyCircle = new FamilyCircle($this->entityManager, new MockClock('2026-11-30 15:00'));
    }

    private function person(string $xref): Person
    {
        return TestEntityManager::person($this->entityManager, $xref);
    }

    /** @param list<Person> $people */
    private static function names(array $people): array
    {
        return array_map(static fn (Person $person): string => $person->getFullName(), $people);
    }

    public function testTheCircleOfAPerson(): void
    {
        $circle = $this->familyCircle->of($this->person('I1'));

        $this->assertSame(['Paul MARTIN', 'Anne PETIT'], self::names($circle['parents']));
        $this->assertSame(['Henri MARTIN', 'Marie ROUX', 'Jean PETIT', 'Rose FAURE'], self::names($circle['grandparents']));
        $this->assertSame(['Julie MARTIN'], self::names($circle['siblings']));
        $this->assertSame('Claire BERNARD', $circle['unions'][0]['spouse']?->getFullName());
        $this->assertSame(['Hugo MARTIN', 'Emma MARTIN'], self::names($circle['children']));
        $this->assertSame([], $circle['grandchildren']);

        // Two generations up, the grandchildren are there
        $this->assertSame(['Louis MARTIN', 'Julie MARTIN'], self::names($this->familyCircle->of($this->person('I8'))['grandchildren']));
    }

    // A birthday on 29 February comes back on the 29th of a leap year, even once the 1st of March of the year before is past
    public function testABirthdayOnALeapDay(): void
    {
        // The others' births left out, so that the furthest birthday of the year is not cut off the list
        foreach ($this->entityManager->getRepository(Person::class)->findAll() as $other) {
            $other->replaceEvents([]);
        }
        $person = $this->person('I1');
        $person->replaceEvents([new Event('BIRT')->setDate(GedcomDate::parse('29 FEB 1980'))]);
        $birthdays = new FamilyCircle($this->entityManager, new MockClock('2027-03-02 10:00'))->birthdays($person);

        $this->assertCount(1, $birthdays);
        $this->assertSame(['2028-02-29', 48], [$birthdays[0]['date']->format('Y-m-d'), $birthdays[0]['age']]);
    }

    // The living ones of the circle, the person included, the nearest birthday first, today's counted
    public function testTheComingBirthdays(): void
    {
        $birthdays = $this->familyCircle->birthdays($this->person('I1'));

        $this->assertSame(
            ['Julie MARTIN 2026-11-30 42 siblings', 'Paul MARTIN 2027-01-08 75 parents', 'Emma MARTIN 2027-02-02 16 children', 'Louis MARTIN 2027-03-12 47 self', 'Anne PETIT 2027-05-17 72 parents', 'Claire BERNARD 2027-07-04 45 spouses'],
            array_map(static fn (array $birthday): string => sprintf('%s %s %d %s', $birthday['person']->getFullName(), $birthday['date']->format('Y-m-d'), $birthday['age'], $birthday['group']), $birthdays)
        );
    }
}
