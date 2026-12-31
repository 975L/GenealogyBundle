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
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The people named like a person: by surname and a given name, by the first given name among the ancestors, with their kinship
#[RequiresPhpExtension('pdo_sqlite')]
class HomonymsTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    // Everyone given a name of their own, the fixture calling them all "Item"
    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree();
        foreach ($this->entityManager->getRepository(Person::class)->findAll() as $person) {
            $person->setName('Name' . $person->getXref(), $person->getSurname());
        }
    }

    private function rename(string $xref, string $givenNames, string $surname): void
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw new \LogicException('Nobody found.');
        $person->setName($givenNames, $surname);
        $this->entityManager->flush();
    }

    /** @return array{names: array<string, string>, ancestors: array<string, string>} */
    private function homonyms(string $xref): array
    {
        $this->entityManager->flush();
        $homonyms = new Kinship($this->entityManager)->homonyms($xref) ?? throw new \LogicException('Nobody found.');
        $told = static fn (array $list): array => array_combine(array_map(static fn (array $homonym): string => $homonym['person']->getXref(), $list), array_column($list, 'relation'));

        return ['names' => $told($homonyms['names']), 'ancestors' => $told($homonyms['ancestors'])];
    }

    // Any given name shared under the same surname, whatever the accents and case, the same first one before the others
    public function testTheSameSurnameAndAGivenName(): void
    {
        $this->rename('I8', 'Anna Zoé', 'Sample');
        $this->rename('I10', 'ZOE', 'SAMPLE');
        $this->rename('I13', 'Anna', 'Sample');
        $this->rename('I15', 'Zoé', 'Other');

        $this->assertSame(['I13' => 'none', 'I10' => 'cousin_1'], $this->homonyms('I8')['names']);
        $this->assertSame(['I8' => 'cousin_1'], $this->homonyms('I10')['names']);
    }

    // The first given name alone counts among the ancestors, whatever their surname, the nearest first and never told in both lists
    public function testTheAncestorsOfTheSameFirstGivenName(): void
    {
        $this->rename('I12', 'Paul Louis', 'Sample');
        $this->rename('I1', 'Paul', 'Other');
        $this->rename('I8', 'Paul', 'Sample');
        $this->rename('I3', 'Louis Paul', 'Other');
        $homonyms = $this->homonyms('I12');

        $this->assertSame(['I8' => 'parent', 'I1' => 'great_grandparent'], $homonyms['ancestors']);
        $this->assertSame([], $homonyms['names']);
    }

    // An ancestor reached by two lines is told once
    public function testAnAncestorReachedTwiceIsToldOnce(): void
    {
        $this->rename('I14', 'Paul', 'Sample');
        $this->rename('I1', 'Paul', 'Other');

        $this->assertSame(['I1' => 'great_grandparent'], $this->homonyms('I14')['ancestors']);
    }

    // A compound name is a name of its own, and an unknown name or surname is nobody's homonym
    public function testCompoundAndUnknownNames(): void
    {
        $this->rename('I8', 'Jean-Paul', 'Sample');
        $this->rename('I10', 'Paul', 'Sample');
        $this->rename('I3', '?', 'Sample');
        $this->rename('I1', '?', 'Sample');
        $this->rename('I11', 'Anna', '');
        $this->rename('I13', 'Anna', '');

        foreach (['I8', 'I3', 'I11'] as $xref) {
            $this->assertSame(['names' => [], 'ancestors' => []], $this->homonyms($xref));
        }
    }

    // Everyone is listed, however many they are
    public function testALongListIsWhole(): void
    {
        for ($index = 0; $index < 40; ++$index) {
            $this->entityManager->persist(new Person('N' . $index)->setName('Marie', 'Sample'));
        }
        $this->rename('I8', 'Marie', 'Sample');

        $this->assertCount(40, $this->homonyms('I8')['names']);
    }

    // A cousin of another generation keeps the generations apart beside the tie
    public function testTheGenerationsApartOfACousin(): void
    {
        $this->rename('I10', 'Anna', 'Sample');
        $this->rename('I12', 'Anna', 'Sample');
        $names = new Kinship($this->entityManager)->homonyms('I10')['names'] ?? [];

        $this->assertSame([['cousin_1', 1]], array_map(static fn (array $homonym): array => [$homonym['relation'], $homonym['removed']], $names));
    }

    public function testNobodyOfThisId(): void
    {
        $this->assertNull(new Kinship($this->entityManager)->homonyms('I999'));
    }
}
