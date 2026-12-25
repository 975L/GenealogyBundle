<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Chart\HourglassLayout;
use c975L\GenealogyBundle\Chart\PdfCanvas;
use c975L\GenealogyBundle\Chart\TreeLayout;
use c975L\GenealogyBundle\Chart\WheelLayout;
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// A date attested by a record when a citation of its event carries a scan: its tick before the birth and after the death, on the interactive tree and in the printed tree leading to the scan, the union of a couple told with its years
#[RequiresPhpExtension('pdo_sqlite')]
class EventActsTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    private FamilyTree $tree;

    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree('tree.ged');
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

    // A document at any depth or outside any folder opens on its page, a file of another kind or hidden on its own
    public function testTheAddressOfAFile(): void
    {
        $this->assertSame('/genealogy_document/Export/Records/item-1.jpg', $this->acts()->address('Export/Records/item-1.jpg'));
        $this->assertSame('/genealogy_document/-/item-1.pdf', $this->acts()->address('item-1.pdf'));
        $this->assertSame('/genealogy_media_file/Records/item-1.svg', $this->acts()->address('Records/item-1.svg'));
        $this->assertSame('/genealogy_media_file/.cache/item-1.jpg', $this->acts()->address('.cache/item-1.jpg'));
    }

    public function testTheRecordAttestingADate(): void
    {
        $john = $this->person('I0001');

        $this->assertSame('/genealogy_document/Records/Sample-Birth-Copy.jpg', $this->acts()->url($john, 'birth'));
        $this->assertSame('https://example.test/genealogy_document/Records/Sample-Birth-Copy.jpg', $this->acts()->url($john, 'birth', true));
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

        $this->assertSame(['act' => 'https://example.test/genealogy_document/Records/Sample-Birth-Copy.jpg'], $john['lines'][1]['parts'][0]);
        $this->assertSame('× 01/07/2000 – 22/10/2005', $john['lines'][2]['text']);

        $pdf = PdfText::of(TestTwig::treePdf($this->entityManager)->poster(TreeLayout::ANCESTORS, $this->person('I0003'), $this->tree));
        $this->assertStringContainsString('/URI (https://example.test/genealogy_document/Records/Sample-Birth-Copy.jpg)', $pdf);
        $this->assertStringContainsString('/URI (https://example.test/genealogy_person/' . TestEntityManager::uidOf($this->entityManager, 'I0001') . ')', $pdf);
    }

    // The wheel ticks the same dates, on the page as in print, the tick beside its date in a line turned like it
    public function testTheWheelTicksTheDates(): void
    {
        $lucy = $this->person('I0003');
        $cells = array_column(WheelLayout::of(AncestorTree::of($lucy), self::trans(), $this->acts()->url(...))->cells, null, 'number');
        $ticks = array_merge([], ...array_column($cells, 'ticks'));
        $this->assertContains('/genealogy_document/Records/Sample-Birth-Copy.jpg', array_column($ticks, 'url'));

        $cell = array_find($cells, static fn ($cell): bool => [] !== $cell->ticks);
        $line = array_find($cell->texts, static fn ($text): bool => str_contains($text->text, '/'));
        $tick = $cell->ticks[0];
        $this->assertSame([$line->size, $line->degrees], [$tick->size, $tick->degrees]);
        $this->assertEqualsWithDelta((PdfCanvas::textWidth($line->text, $line->size) + $tick->size) / 2, hypot($line->x - $tick->x, $line->y - $tick->y), 0.01);

        // Nothing left of the places of the ticks in the texts, nor any tick without the records
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x1f]/', implode('', array_map(static fn ($cell): string => implode('', array_column($cell->texts, 'text')), $cells)));
        $this->assertSame([], array_merge([], ...array_column(WheelLayout::of(AncestorTree::of($lucy), self::trans())->cells, 'ticks')));

        $this->assertStringContainsString('/URI (https://example.test/genealogy_document/Records/Sample-Birth-Copy.jpg)', PdfText::of(TestTwig::wheelPdf($this->entityManager)->poster($lucy)));
        $html = TestTwig::create(null, $this->entityManager)->render('@c975LGenealogy/tree/wheel.html.twig', ['person' => $lucy, 'ancestors' => AncestorTree::of($lucy)->people, 'tree' => AncestorTree::of($lucy), 'wheel' => WheelLayout::of(AncestorTree::of($lucy), self::trans(), $this->acts()->url(...))]);
        $this->assertStringContainsString('<a href="/genealogy_document/Records/Sample-Birth-Copy.jpg" class="genealogy-wheel__act"', $html);
    }

    public function testTheInteractiveTreeTicksTheDatesAndTellsTheUnions(): void
    {
        $lucy = $this->person('I0003');
        $html = TestTwig::create(null, $this->entityManager)->render('@c975LGenealogy/tree/tree.html.twig', ['person' => $lucy, 'chart' => HourglassLayout::of($lucy, $this->tree, self::trans())]);

        $this->assertStringContainsString('<a href="/genealogy_document/Records/Sample-Birth-Copy.jpg" class="genealogy-chart__act">', $html);
        $this->assertStringContainsString('× 01/07/2000 – 22/10/2005', $html);
        $this->assertSame(1, substr_count($html, 'genealogy-chart__act"'));
    }

    public function testTheComponentsWriteAUnionAndAnEventAsEveryPage(): void
    {
        $family = $this->family();
        $family->getEvent('MARR')?->setCitations([['source' => 'S0001', 'page' => null, 'note' => null, 'media' => 'O0002']]);
        $twig = TestTwig::create(null, $this->entityManager);

        $dates = $twig->render('@c975LGenealogy/components/Union/Dates.html.twig', ['family' => $family]);
        $this->assertSame('<span class="genealogy-people__years">× <a href="/genealogy_document/Records/Sample-Birth-Copy.jpg" class="genealogy-act" title="Voir l&#039;acte qui atteste cette date">✓</a> 01/07/2000 – 22/10/2005</span>', trim($dates));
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
