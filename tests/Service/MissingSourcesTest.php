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
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;

// The civil records no citation proves among the ancestors, the nearest generation at a time, a record searched for in vain giving way to the next, and where to look for each
#[RequiresPhpExtension('pdo_sqlite')]
class MissingSourcesTest extends TestCase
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

    public function testThePersonFirstThenTheParentsOnceSearchedForInVain(): void
    {
        $this->assertSame([1, ['I1:birth']], $this->generation($this->missingSources()));

        $this->entityManager->persist(new UnfoundRecord('I1', 'birth', 'Birth of Item One'));
        $this->entityManager->flush();

        // The marriage of the parents with the father, a death read for the deceased only, the citation of a person's sheet proving none of their records
        $this->assertSame([2, ['I2:birth', 'F1:marriage', 'I2:death', 'I3:birth']], $this->generation($this->missingSources()));
    }

    public function testARecordProvenIsNotAsked(): void
    {
        $missingSources = $this->missingSources();
        foreach (['I1:birth', 'I2:birth', 'F1:marriage', 'I2:death', 'I3:birth'] as $key) {
            [$xref, $kind] = explode(':', $key);
            $this->entityManager->persist(new UnfoundRecord($xref, $kind, $key));
        }
        $this->entityManager->flush();

        // The birth of I5 carries the highest certainty
        $this->assertSame([3, ['I4:birth', 'F2:marriage', 'I4:death', 'I5:death']], $this->generation($missingSources));
    }

    public function testTheRecordsOfAPersonAndTheirNames(): void
    {
        $missingSources = $this->missingSources();
        $this->entityManager->persist(new UnfoundRecord('I1', 'birth', 'Birth of Item One'));
        $this->entityManager->flush();

        $this->assertSame(['F1:marriage', 'I3:birth'], array_column($missingSources->ofPerson('I1', 'I3'), 'key'));
        $this->assertSame([], $missingSources->ofPerson('I1', 'I5'));
        $this->assertSame('Mariage de Item TWO & Item THREE', $missingSources->label('F1', 'marriage'));
        $this->assertNull($missingSources->label('I1', 'marriage'));
        $this->assertNull($missingSources->label('I999', 'birth'));
        $this->assertNull($missingSources->nextGeneration('I999'));
    }

    public function testWhereToLook(): void
    {
        $this->assertSame(['hint' => 'unknown_place', 'parameters' => []], MissingSources::where(null, 1850, 2026));
        $this->assertSame(['hint' => 'archives_year', 'parameters' => ['%town%' => 'Town', '%region%' => ' (Region, Country)', '%year%' => '1850']], MissingSources::where('Town, Region, Country', 1850, 2026));
        $this->assertSame('town_hall', MissingSources::where('Town', 1950, 2026)['hint']);
        $this->assertSame(['hint' => 'archives', 'parameters' => ['%town%' => 'Town', '%region%' => '', '%year%' => '']], MissingSources::where(' Town ,', null, 2026));
    }

    private function missingSources(): MissingSources
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new MissingSources($this->entityManager, new TagAwareAdapter(new ArrayAdapter()), new UnfoundRecordRepository($registry), new MockClock('2026-12-07'), TestTwig::translator());
    }

    // The generation listed and the keys of its records, in their order
    /** @return array{0: ?int, 1: list<string>} */
    private function generation(MissingSources $missingSources): array
    {
        $generation = $missingSources->nextGeneration('I1');

        return [$generation['generation'] ?? null, array_column($generation['records'] ?? [], 'key')];
    }
}
