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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Service\LifeLine;
use PHPUnit\Framework\TestCase;

// A life told in its order, with what happened to the closest relatives while it lasted and each source given once
class LifeLineTest extends TestCase
{
    private Person $person;

    private Family $union;

    // A person of 1870-1915, orphaned of their father as a child, married with two children, one born after their death
    protected function setUp(): void
    {
        $parents = new Family('F0')->setSpouses(self::person('I2', Sex::Male, ['DEAT' => '1875']), self::person('I3', Sex::Female, ['DEAT' => '3 MAR 1920']));
        $this->person = self::person('I1', Sex::Female, ['DEAT' => '1 FEB 1915', 'OCCU' => null, 'BURI' => null, 'RESI' => '1900', 'BIRT' => '2 JAN 1870'])->setParentFamily($parents);
        $this->union = new Family('F1')->setSpouses(self::person('I4', Sex::Male, ['DEAT' => 'ABT 1914']), $this->person)->replaceEvents([self::event('MARR', '5 MAY 1890')]);
        $this->union->getChildren()->add(self::person('I5', Sex::Unknown, ['BIRT' => '1900', 'DEAT' => '4 JUN 1901']));
        $this->union->getChildren()->add(self::person('I6', Sex::Male, ['BIRT' => '1916']));
    }

    public function testTheLifeIsToldInItsOrder(): void
    {
        $lines = array_map(static fn (array $line): string => trim($line['event']->getKind() . ' ' . $line['tie']), $this->life()['lines']);

        $this->assertSame(['BIRT', 'DEAT father', 'MARR with', 'RESI', 'BIRT child_u', 'DEAT child_u', 'DEAT spouse_m', 'OCCU', 'DEAT', 'BURI'], $lines);
    }

    public function testTheSourcesAreGivenOnce(): void
    {
        $act = self::citation('Act 1', 'O1', 'Transcribed');
        $child = self::citation('Act 2');
        $this->person->setCitations([$act, $child, self::citation('Act 3'), self::citation('Act 3')]);
        $this->person->getEvent('BIRT')?->setCitations([$act, $act]);
        $this->union->setCitations([self::citation('Act 4')]);
        $this->union->getChildren()->first()->getEvent('BIRT')?->setCitations([$child, self::citation('Act 5')]);
        $life = $this->life();
        $pages = static fn (array $citations): array => array_column($citations, 'page');

        // The relative's own sources stay on their sheet, those of the union join its marriage, what no line gives is left for the end
        $this->assertSame(['Act 1'], $pages($life['lines'][0]['citations']));
        $this->assertSame(['Act 4'], $pages($life['lines'][2]['citations']));
        $this->assertSame(['Act 2'], $pages($life['lines'][4]['citations']));
        $this->assertSame(['Act 3'], $pages($life['others']));
    }

    // A union without any event still has its sources told, and a person alone nothing
    public function testAUnionWithoutEventAndAPersonAlone(): void
    {
        $this->union->replaceEvents([])->setCitations([self::citation('Act 4')]);
        $this->assertSame(['Act 4'], array_column($this->life()['others'], 'page'));
        $this->assertSame(['lines' => [], 'others' => []], LifeLine::of(new Person('I9'), []));
    }

    /** @return array{lines: list<array<string, mixed>>, others: list<array<string, mixed>>} */
    private function life(): array
    {
        return LifeLine::of($this->person, [['spouse' => $this->union->getHusband(), 'family' => $this->union]]);
    }

    /** @param array<string, ?string> $events */
    private static function person(string $xref, Sex $sex, array $events): Person
    {
        return new Person($xref)->setSex($sex)->replaceEvents(array_map(self::event(...), array_keys($events), $events));
    }

    private static function event(string $kind, ?string $date): Event
    {
        return new Event($kind)->setDate(GedcomDate::parse($date));
    }

    /** @return array{source: string, page: string, note: ?string, media: ?string} */
    private static function citation(string $page, ?string $media = null, ?string $note = null): array
    {
        return ['source' => 'S1', 'page' => $page, 'note' => $note, 'media' => $media];
    }
}
