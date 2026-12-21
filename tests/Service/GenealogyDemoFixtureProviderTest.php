<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\GenealogyDemoFixtureProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class GenealogyDemoFixtureProviderTest extends TestCase
{
    // The demo tree persists in one flush, the way the demo loader does it, with four generations above its first person
    public function testTheDemoTreeLoadsInOneFlush(): void
    {
        $entityManager = TestEntityManager::create();
        $fixtures = iterator_to_array(new GenealogyDemoFixtureProvider(new GedcomParser(), new RecordMapper())->getDemoFixtures(), false);
        foreach ($fixtures as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $entityManager->clear();

        $this->assertCount(15, $entityManager->getRepository(Person::class)->findAll());
        $this->assertCount(6, $entityManager->getRepository(Family::class)->findAll());
        $this->assertCount(8, $entityManager->getRepository(Place::class)->findAll());
        $this->assertSame('I12', TestEntityManager::xrefOf($entityManager, $entityManager->getRepository(Fact::class)->findAll()[0]->getUid()));
        $louis = $entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1']);
        $this->assertSame('Émile MARTIN', $louis?->getFather()?->getFather()?->getFather()?->getFullName());
        $this->assertSame(45.764, $louis->getEvent('BIRT')?->getPlace()?->getLatitude());
    }
}
