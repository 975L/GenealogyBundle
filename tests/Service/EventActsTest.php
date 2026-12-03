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
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\HourglassLayout;
use c975L\GenealogyBundle\Chart\TreeLayout;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// A date attested by a record when a citation of its event carries a scan: its tick before the birth and after the death, on the interactive tree and in the printed tree leading to the scan, the union of a couple told with its years
#[RequiresPhpExtension('pdo_sqlite')]
class EventActsTest extends TestCase
{
    private EntityManager $entityManager;

    private FamilyTree $tree;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');
        new GedcomImporter(new GedcomParser(), new RecordMapper(), $this->entityManager, $configService, TestTwig::translator())->import(\dirname(__DIR__) . '/Fixtures/tree.ged');
        $this->entityManager->clear();
        $this->tree = FamilyTree::load($this->entityManager, true);
    }

    private function acts(): EventActs
    {
        return new EventActs($this->entityManager, TestTwig::urlGenerator());
    }

    private function person(string $xref): Person
    {
        return $this->tree->get($xref) ?? throw new \LogicException('Nobody found.');
    }

    public function testTheRecordAttestingADate(): void
    {
        $john = $this->person('I0001');

        $this->assertSame('/genealogy_document/records/Sample-Birth-Copy.jpg', $this->acts()->url($john, 'birth'));
        $this->assertSame('https://example.test/genealogy_document/records/Sample-Birth-Copy.jpg', $this->acts()->url($john, 'birth', true));
        $this->assertNull($this->acts()->url($john, 'death'));
        $this->assertNull($this->acts()->url($this->family(), 'marriage'));
        $this->assertSame([2000, 2005], [EventActs::year($this->family(), 'marriage'), EventActs::year($this->family(), 'divorce')]);
    }

    public function testThePrintedTreeTicksTheDatesAndTellsTheUnions(): void
    {
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $this->person('I0003'), $this->tree, static fn (string $key, array $parameters = []): string => $key, fn (Person | Family $record, string $date): ?string => $this->acts()->url($record, $date, true));
        $john = array_values(array_filter($layout->boxes, static fn (array $box): bool => str_starts_with($box['lines'][0]['text'], 'John')))[0];

        $this->assertSame(['act' => 'https://example.test/genealogy_document/records/Sample-Birth-Copy.jpg'], $john['lines'][1]['parts'][0]);
        $this->assertSame('× 2000 – 2005', $john['lines'][2]['text']);

        $pdf = TestTwig::treePdf($this->entityManager)->poster(TreeLayout::ANCESTORS, $this->person('I0003'), $this->tree);
        $this->assertStringContainsString('/URI (https://example.test/genealogy_document/records/Sample-Birth-Copy.jpg)', $pdf);
        $this->assertStringContainsString('/URI (https://fr.wikipedia.org/wiki/Num%C3%A9rotation_de_Sosa-Stradonitz)', $pdf);
    }

    public function testTheInteractiveTreeTicksTheDatesAndTellsTheUnions(): void
    {
        $lucy = $this->person('I0003');
        $html = TestTwig::create(null, $this->entityManager)->render('@c975LGenealogy/tree/tree.html.twig', ['person' => $lucy, 'chart' => HourglassLayout::of($lucy, $this->tree)]);

        $this->assertStringContainsString('<a href="/genealogy_document/records/Sample-Birth-Copy.jpg" class="genealogy-chart__act">', $html);
        $this->assertStringContainsString('× 2000 – 2005', $html);
        $this->assertSame(1, substr_count($html, 'genealogy-chart__act"'));
    }

    // The union of John and Mary, married in 2000 and divorced in 2005
    private function family(): Family
    {
        return $this->tree->unions($this->person('I0001'))[0]['family'];
    }
}
