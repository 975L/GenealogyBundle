<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\AncestorReliability;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The ancestors marked proven by a scan or the highest certainty of a citation, sourced by any other, through their sheet, events or unions; and the dates that cannot be right
#[RequiresPhpExtension('pdo_sqlite')]
class AncestorReliabilityTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');
        new GedcomImporter(new GedcomParser(), new RecordMapper(), $this->entityManager, $configService, TestTwig::translator())->import(\dirname(__DIR__) . '/Fixtures/reliability.ged');
        $this->entityManager->clear();
    }

    // The certainty and the scan of a citation are kept from the GEDCOM
    public function testTheCitationsKeepTheirCertaintyAndScan(): void
    {
        $this->assertSame([['source' => 'S1', 'page' => null, 'note' => null, 'quality' => null, 'scan' => true, 'media' => 'O1']], TestEntityManager::person($this->entityManager, 'I2')->getCitations());
        $this->assertSame(3, TestEntityManager::person($this->entityManager, 'I5')->getEvents()->first()?->getCitations()[0]['quality']);
    }

    public function testEachGenerationAndAncestor(): void
    {
        $reliability = new AncestorReliability($this->entityManager)->of('I1');
        $this->assertNotNull($reliability);

        $this->assertSame([[1, 1, 1, 0], [2, 2, 2, 1], [3, 4, 2, 1]], array_map(static fn (array $generation): array => [$generation['generation'], $generation['possible'], $generation['known'], $generation['proven']], $reliability['generations']));
        $levels = [];
        foreach ($reliability['generations'] as $generation) {
            foreach ($generation['ancestors'] as $ancestor) {
                $levels[$ancestor['number']] = $ancestor['level'];
            }
        }
        // The mother has no citation of her own, her union has one
        $this->assertSame([1 => 'unsourced', 2 => 'proven', 3 => 'sourced', 4 => 'unsourced', 5 => 'proven'], $levels);
    }

    public function testTheDatesToCheck(): void
    {
        $reliability = new AncestorReliability($this->entityManager)->of('I1');
        $this->assertNotNull($reliability);

        $this->assertSame([
            [2, 'I2', 'born_after_death', ['%year%' => 1948]],
            [3, 'I3', 'mother_too_old', ['%age%' => 70]],
            [4, 'I4', 'death_before_birth', []],
            [4, 'I4', 'parent_too_young', ['%age%' => 5]],
            [4, 'I4', 'born_after_death', ['%year%' => 1910]],
            [5, 'I5', 'too_old', ['%age%' => 115]],
        ], array_map(static fn (array $issue): array => [$issue['number'], $issue['person']->getXref(), $issue['issue'], $issue['parameters']], $reliability['issues']));
    }

    public function testSomeoneUnknownHasNone(): void
    {
        $this->assertNull(new AncestorReliability($this->entityManager)->of('I999'));
        $this->assertInstanceOf(Person::class, new AncestorReliability($this->entityManager)->of('I3')['person'] ?? null);
    }
}
