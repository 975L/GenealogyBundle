<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class FamilyCircleTest extends TestCase
{
    private EntityManager $entityManager;

    private FamilyCircle $familyCircle;

    // The demo tree, a fictional family over four generations, on 30 November 2026
    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->familyCircle = new FamilyCircle($this->entityManager);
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
}
