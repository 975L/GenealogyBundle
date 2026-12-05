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
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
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
        $this->assertSame(['01/07/2000', '22/10/2005'], [EventActs::date($this->family(), 'marriage', self::trans()), EventActs::date($this->family(), 'divorce', self::trans())]);
    }

    // The dates written in French
    private static function trans(): \Closure
    {
        return EventActs::translator(TestTwig::translator());
    }

    // A date as far as it is known, day, month or year, marked as the GEDCOM qualifies it, a range by its two years
    public function testADateAsFarAsItIsKnown(): void
    {
        $key = static fn (string $date): ?string => new Event('BIRT')->setDate(GedcomDate::parse($date))->getDateKey();
        $printed = static fn (string $date, bool $full = true): ?string => EventActs::format($key($date), self::trans(), $full);

        $this->assertSame(['1944-10-02', '1944-10', 'before 1944-10-02', 'between 1850 1860'], [$key('2 OCT 1944'), $key('OCT 1944'), $key('BEF 2 OCT 1944'), $key('BET 1850 AND 1860')]);
        $this->assertSame(['02/10/1944', '10/1944', '1944', '04/03/950'], [$printed('2 OCT 1944'), $printed('OCT 1944'), $printed('1944'), EventActs::format('0950-03-04', self::trans())]);
        $this->assertSame(['v. 1850', 'av. 02/10/1944', 'ap. 03/1900', '1850/1860', 'ap. 1850', 'dès 1900', '1900/1910', 'jusq. 1900', '1850'], [$printed('ABT 1850'), $printed('BEF 2 OCT 1944'), $printed('AFT MAR 1900'), $printed('BET 1850 AND 1860'), $printed('BET 1850'), $printed('FROM 1900'), $printed('FROM 1900 TO 1910'), $printed('TO 1900'), $printed('INT 1850 (from a deed)')]);
        $this->assertSame(['v. 1850', '1944', null], [$printed('ABT APR 1850', false), $printed('2 OCT 1944', false), EventActs::format(null, self::trans())]);

        $person = new Person('I9')->setLifeSpan(null, 1850, true)->setLifeDates(null, '1850-05-06');
        $this->assertSame(['? – 06/05/1850', '?–1850'], [EventActs::lifeSpan($person, self::trans()), EventActs::lifeSpan($person, self::trans(), false)]);
        $this->assertSame('v. 04/1850 – 1922', EventActs::lifeSpan(new Person('I8')->setLifeSpan(1850, 1922, true)->setLifeDates('about 1850-04', null), self::trans()));
    }

    public function testThePrintedTreeTicksTheDatesAndTellsTheUnions(): void
    {
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $this->person('I0003'), $this->tree, static fn (string $key, array $parameters = []): string => $key, fn (Person | Family $record, string $date): ?string => $this->acts()->url($record, $date, true));
        $john = array_values(array_filter($layout->boxes, static fn (array $box): bool => str_starts_with($box['lines'][0]['text'], 'John')))[0];

        $this->assertSame(['act' => 'https://example.test/genealogy_document/records/Sample-Birth-Copy.jpg'], $john['lines'][1]['parts'][0]);
        $this->assertSame('× 01/07/2000 – 22/10/2005', $john['lines'][2]['text']);

        $pdf = TestTwig::treePdf($this->entityManager)->poster(TreeLayout::ANCESTORS, $this->person('I0003'), $this->tree);
        $this->assertStringContainsString('/URI (https://example.test/genealogy_document/records/Sample-Birth-Copy.jpg)', $pdf);
        $this->assertStringContainsString('/URI (https://example.test/genealogy_person/I0001)', $pdf);
    }

    public function testTheInteractiveTreeTicksTheDatesAndTellsTheUnions(): void
    {
        $lucy = $this->person('I0003');
        $html = TestTwig::create(null, $this->entityManager)->render('@c975LGenealogy/tree/tree.html.twig', ['person' => $lucy, 'chart' => HourglassLayout::of($lucy, $this->tree, self::trans())]);

        $this->assertStringContainsString('<a href="/genealogy_document/records/Sample-Birth-Copy.jpg" class="genealogy-chart__act">', $html);
        $this->assertStringContainsString('× 01/07/2000 – 22/10/2005', $html);
        $this->assertSame(1, substr_count($html, 'genealogy-chart__act"'));
    }

    public function testTheComponentsWriteAUnionAndAnEventAsEveryPage(): void
    {
        $family = $this->family();
        $family->getEvent('MARR')?->setCitations([['source' => 'S0001', 'page' => null, 'note' => null, 'media' => 'O0002']]);
        $twig = TestTwig::create(null, $this->entityManager);

        $dates = $twig->render('@c975LGenealogy/components/Union/Dates.html.twig', ['family' => $family]);
        $this->assertSame('<span class="genealogy-people__years">× <a href="/genealogy_document/records/Sample-Birth-Copy.jpg" class="genealogy-act" title="Voir l&#039;acte qui atteste cette date">✓</a> 01/07/2000 – 22/10/2005</span>', trim($dates));
        $this->assertSame('', trim($twig->render('@c975LGenealogy/components/Union/Dates.html.twig', ['family' => new Family('F9')])));

        $marriage = $family->getEvent('MARR') ?? throw new \LogicException('No marriage.');
        $line = $twig->render('@c975LGenealogy/components/Event/Line.html.twig', ['event' => $marriage->setAddress('1 Main street'), 'link' => false]);
        $this->assertSame('<strong>Mariage</strong> · 1 juillet 2000 · Town-B, County-B, Country · 1 Main street', trim($line));
        $this->assertStringNotContainsString('1 Main street', $twig->render('@c975LGenealogy/components/Event/Line.html.twig', ['event' => $marriage->setAddress(null), 'place' => false]));
    }

    // The union of John and Mary, married in 2000 and divorced in 2005
    private function family(): Family
    {
        return $this->tree->unions($this->person('I0001'))[0]['family'];
    }
}
