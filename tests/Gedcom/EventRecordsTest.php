<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use PHPUnit\Framework\TestCase;

// The civil records tied to the events they tell, attached to them in the software or named after their people, and the one the tick of a date leads to
class EventRecordsTest extends TestCase
{
    // The record attached under the birth goes before the family book its source carries, once for its picture and its PDF, a document that is no civil record left out
    public function testARecordAttachedToItsEvent(): void
    {
        $birth = $this->person("1 BIRT\n2 DATE 1970\n2 SOUR @S1@\n3 PAGE Page 5\n3 OBJE @O1@\n2 OBJE @O1@\n2 OBJE @O2@\n2 OBJE @O3@\n2 OBJE @O4@", [
            'O1' => 'Records/SampleJohn-ExampleMary-FamilyBook-I8-I9.pdf',
            'O2' => 'Records/SampleJohn-BirthRecord-1999-05-03-I1.jpg',
            'O3' => 'Records/SampleJohn-BirthRecord-1999-05-03-I1.pdf',
            'O4' => 'Records/SampleJohn-Horoscope-I1.pdf',
        ])->getEvent('BIRT');

        $this->assertSame([['', 'O2', 'Birth record · 03/05/1999'], ['S1', 'O1', 'Page 5']], self::cited($birth));
        $this->assertTrue($birth?->getCitations()[0]['scan'] ?? false);
    }

    // A record attached elsewhere is tied by its name, to the birth or the death of the person it names alone, a baptism to the birth when no christening is known
    public function testARecordNamedAfterItsPerson(): void
    {
        $media = [
            'O1' => 'Records/SampleJohn-DeathRecord-I1.jpg',
            'O2' => 'Records/SampleLucy-BirthRecord-I2.jpg',
            'O3' => 'Records/SampleJohn-BaptismRecord-I1.jpg',
            'O4' => 'Records/SampleJohn-BirthRecord.jpg',
        ];
        $person = $this->person("1 BIRT\n2 DATE 1900\n1 DEAT\n2 DATE 1980\n1 OBJE @O2@", $media);

        $this->assertSame([['', 'O3', 'Baptism record']], self::cited($person->getEvent('BIRT')));
        $this->assertSame([['', 'O1', 'Death record']], self::cited($person->getEvent('DEAT')));

        $christened = $this->person("1 BIRT\n2 DATE 1900\n1 CHR\n2 DATE 1900", $media);
        $this->assertSame([], self::cited($christened->getEvent('BIRT')));
        $this->assertSame([['', 'O3', 'Baptism record']], self::cited($christened->getEvent('CHR')));
    }

    // Someone else's record cited by an event stays behind the one of the event
    public function testTheRecordOfThePersonGoesFirst(): void
    {
        $person = $this->person("1 BIRT\n2 DATE 1900\n2 SOUR @S1@\n3 OBJE @O1@\n2 SOUR @S2@\n3 OBJE @O2@", ['O1' => 'Records/SampleLucy-BirthRecord-I2.jpg', 'O2' => 'Records/SampleJohn-BirthRecord-I1.jpg']);

        $this->assertSame([['S2', 'O2', null], ['S1', 'O1', null]], self::cited($person->getEvent('BIRT')));
    }

    // A marriage record is the one of the couple it names, never of another union nor of a couple with a spouse unknown
    public function testAMarriageNamedAfterItsCouple(): void
    {
        $media = $this->media(['O1' => 'Records/SampleJohn-ExampleMary-MarriageRecord-I1-I2.jpg', 'O2' => 'Records/SampleJohn-OtherAnn-MarriageRecord-I1-I3.jpg']);
        $people = ['I1' => new Person('I1'), 'I2' => new Person('I2')];
        $mapper = new RecordMapper();
        $mapper->start([], '');
        $marriage = static function (string $spouses) use ($mapper, $people, $media): ?Event {
            $family = new Family('F1');
            $mapper->mapFamily($family, new GedcomParser()->parse("0 HEAD\n1 CHAR UTF-8\n0 @F1@ FAM\n" . $spouses . "1 MARR\n2 DATE 2000\n0 TRLR\n")['FAM']['F1'], $people, $media);

            return $family->getEvent('MARR');
        };

        $this->assertSame([['', 'O1', 'Marriage record']], self::cited($marriage("1 HUSB @I1@\n1 WIFE @I2@\n")));
        $this->assertSame([], self::cited($marriage("1 HUSB @I1@\n")));
    }

    /** @param array<string, string> $paths */
    private function person(string $record, array $paths): Person
    {
        $person = new Person('I1');
        $mapper = new RecordMapper();
        $mapper->start([], '');
        $mapper->mapPerson($person, new GedcomParser()->parse("0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n" . $record . "\n0 TRLR\n")['INDI']['I1'], [], $this->media($paths));

        return $person;
    }

    /**
     * @param array<string, string> $paths
     *
     * @return array<string, Media>
     */
    private function media(array $paths): array
    {
        $media = [];
        foreach ($paths as $xref => $path) {
            $media[$xref] = new Media($xref)->setPath($path);
        }

        return $media;
    }

    /** @return list<array{string, ?string, ?string}> */
    private static function cited(?Event $event): array
    {
        return array_map(static fn (array $citation): array => [$citation['source'], $citation['media'] ?? null, $citation['page']], $event?->getCitations() ?? []);
    }
}
