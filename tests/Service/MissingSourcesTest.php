<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The civil records no citation proves among the ancestors, the nearest generation at a time, a record searched for in vain giving way to the next
#[RequiresPhpExtension('pdo_sqlite')]
class MissingSourcesTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree('reliability.ged');
    }

    public function testThePersonFirstThenTheParentsOnceSearchedForInVain(): void
    {
        $this->assertSame([1, ['I1:birth']], $this->generation($this->missingSources()));

        $this->entityManager->persist(new UnfoundRecord($this->uid('I1'), 'birth', 'Birth of Item One'));
        $this->entityManager->flush();

        // The marriage of the parents with the father, a death read for the deceased only, the citation of a person's sheet proving none of their records
        $this->assertSame([2, ['I2:birth', 'F1:marriage', 'I2:death', 'I3:birth']], $this->generation($this->missingSources()));
    }

    // The records kept for the request, a record marked in between left out only once the service is reset
    public function testTheRecordsKeptUntilReset(): void
    {
        $missingSources = $this->missingSources();
        $this->assertSame([1, ['I1:birth']], $this->generation($missingSources));

        $this->entityManager->persist(new UnfoundRecord($this->uid('I1'), 'birth', 'Birth of Item One'));
        $this->entityManager->flush();
        $this->assertSame([1, ['I1:birth']], $this->generation($missingSources));
        $this->assertSame(['I1:birth'], $this->keys($missingSources->ofPerson($this->uid('I1'), $this->uid('I1'))));

        $missingSources->reset();
        $this->assertSame([2, ['I2:birth', 'F1:marriage', 'I2:death', 'I3:birth']], $this->generation($missingSources));
    }

    public function testARecordProvenIsNotAsked(): void
    {
        $missingSources = $this->missingSources();
        foreach (['I1:birth', 'I2:birth', 'F1:marriage', 'I2:death', 'I3:birth'] as $key) {
            [$xref, $kind] = explode(':', $key);
            $this->entityManager->persist(new UnfoundRecord($this->uid($xref), $kind, $key));
        }
        $this->entityManager->flush();

        // The birth of I5 carries the highest certainty
        $this->assertSame([3, ['I4:birth', 'F2:marriage', 'I4:death', 'I5:death']], $this->generation($missingSources));
    }

    public function testTheRecordsOfAPersonAndTheirNames(): void
    {
        $missingSources = $this->missingSources();
        $this->entityManager->persist(new UnfoundRecord($this->uid('I1'), 'birth', 'Birth of Item One'));
        $this->entityManager->flush();

        // Whatever their generation, the nearest or a further one
        $this->assertSame(['F1:marriage', 'I3:birth'], $this->keys($missingSources->ofPerson($this->uid('I1'), $this->uid('I3'))));
        $this->assertSame(['F2:marriage', 'I5:death'], $this->keys($missingSources->ofPerson($this->uid('I1'), $this->uid('I5'))));
        $this->assertSame([], $missingSources->ofPerson($this->uid('I1'), 'I999'));
        $this->assertSame('Mariage de Item TWO & Item THREE', $missingSources->label($this->uid('F1'), 'marriage'));
        $this->assertNull($missingSources->label($this->uid('I1'), 'marriage'));
        $this->assertNull($missingSources->label('I999', 'birth'));
        $this->assertNull($missingSources->nextGeneration('I999'));
    }

    public function testEveryGenerationWithTheTieOfItsPeople(): void
    {
        $generations = $this->missingSources()->generations($this->uid('I1'));

        $this->assertSame([1, 2, 3], array_column($generations, 'generation'));
        $this->assertSame(['I4:birth', 'F2:marriage', 'I4:death', 'I5:death'], $this->keys($generations[2]['records']));
        $this->assertNull($generations[0]['records'][0]['tie']);
        $this->assertSame(['relation' => 'parent', 'parameters' => []], $generations[1]['records'][0]['tie']);
        $this->assertSame(['relation' => 'grandparent', 'parameters' => []], $generations[2]['records'][0]['tie']);
        $this->assertSame(['relation' => 'ancestor', 'parameters' => ['%generations%' => 4]], MissingSources::tie(5));
        $this->assertSame([], $this->missingSources()->generations('I999'));
    }

    private function missingSources(): MissingSources
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new MissingSources($this->entityManager, new TagAwareAdapter(new ArrayAdapter()), new UnfoundRecordRepository($registry), TestTwig::translator());
    }

    // The generation listed and the keys of its records, in their order
    /** @return array{0: ?int, 1: list<string>} */
    private function generation(MissingSources $missingSources): array
    {
        $generation = $missingSources->nextGeneration($this->uid('I1'));

        return [$generation['generation'] ?? null, $this->keys($generation['records'] ?? [])];
    }

    // The uid of the person or family holding this id in the test tree
    private function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }

    // The keys of the records, written with the ids of the fixtures
    /**
     * @param list<array{key: string}> $records
     *
     * @return list<string>
     */
    private function keys(array $records): array
    {
        return array_map(function (array $record): string {
            [$uid, $kind] = explode(':', $record['key']);

            return TestEntityManager::xrefOf($this->entityManager, $uid) . ':' . $kind;
        }, $records);
    }
}
