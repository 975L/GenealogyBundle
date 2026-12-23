<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Gedcom\GedcomNode;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// What the events tell and a media path kept from the media folder on, a relative one whole, an absolute one without that folder as its file name, ".." never
class RecordMapperTest extends TestCase
{
    #[DataProvider('paths')]
    public function testTheMediaPathKept(string $path, string $kept): void
    {
        $this->assertSame($kept, RecordMapper::mediaPath($path, 'Medias'));
    }

    // What an event tells from its value and its TYPE, a text repeating its TYPE left alone
    #[DataProvider('values')]
    public function testTheValueOfAnEvent(string $record, ?string $value, ?string $address): void
    {
        $event = $this->event($record);

        $this->assertTrue(RecordMapper::isKept($event, RecordMapper::PERSON_EVENTS));
        $this->assertSame($value, RecordMapper::eventValue($event));
        $this->assertSame($address, RecordMapper::eventAddress($event));
    }

    /** @return list<array{string, ?string, ?string}> */
    public static function values(): array
    {
        return [
            ["1 EVEN Item award 1\n2 TYPE Prize", 'Prize : Item award 1', null],
            ["1 EVEN Prize of the year\n2 TYPE Prize", 'Prize of the year', null],
            ["1 EVEN\n2 TYPE Prize", 'Prize', null],
            ["1 FACT 180 cm\n2 TYPE Height", 'Height : 180 cm', null],
            ["1 BIRT Y\n2 TYPE Birth of someone", null, null],
            ["1 RESI\n2 TYPE 1 Main street\n2 PLAC Town-A", null, '1 Main street'],
            ["1 RESI\n2 TYPE Home\n2 ADDR 2 Side street", null, '2 Side street'],
            ["1 RESI\n2 NOTE Lodged with a cousin", null, null],
        ];
    }

    // What a custom event is named by on the pages, its TYPE, apart from its words, the caption the software writes from the type and the names dropped; Gramps' residence of a couple a residence
    #[DataProvider('typed')]
    public function testAnEventByWhatItIs(string $record, string $kind, ?string $type, ?string $value, ?string $address): void
    {
        $event = RecordMapper::typed($this->event($record));

        $this->assertSame([$kind, $type, $value, $address], [$event->getKind(), $event->getType(), $event->getValue(), $event->getAddress()]);
    }

    /** @return list<array{string, string, ?string, ?string, ?string}> */
    public static function typed(): array
    {
        return [
            ["1 EVEN Civil baptism MARTIN, Jean\n2 TYPE Civil baptism", 'EVEN', 'Civil baptism', null, null],
            ["1 EVEN Choked on a bone\n2 TYPE Cause Of Death", 'EVEN', 'Cause Of Death', 'Choked on a bone', null],
            ["1 EVEN\n2 TYPE Separation", 'EVEN', 'Separation', null, null],
            ["1 FACT 180 cm\n2 TYPE Height", 'FACT', 'Height', '180 cm', null],
            ["1 EVEN 1 Main street\n2 TYPE Residence\n2 PLAC Town-A", 'RESI', null, null, '1 Main street'],
            ["1 _MILT Navy\n2 TYPE Military Service", '_MILT', null, 'Military Service : Navy', null],
            ['1 OCCU Engineer', 'OCCU', null, 'Engineer', null],
        ];
    }

    // The events telling nothing to a reader: the id of a merged record, a residence without place, address nor source, a kind not kept
    #[DataProvider('leftOut')]
    public function testAnEventTellingNothingIsLeftOut(string $record): void
    {
        $this->assertFalse(RecordMapper::isKept($this->event($record), RecordMapper::PERSON_EVENTS));
    }

    /** @return list<array{string}> */
    public static function leftOut(): array
    {
        return [["1 FACT I0015\n2 TYPE Merged id"], ["1 RESI\n2 DATE 1900"], ['1 RESI'], ['1 MARR']];
    }

    // The names beside the first one with their kind, one repeating it or another left out whatever its case, as an empty one
    public function testTheOtherNamesOfAPerson(): void
    {
        $names = static fn (string $record): array => array_map(static fn (array $name): string => ($name['type'] ?? '-') . ' ' . $name['givenNames'] . '/' . $name['surname'], RecordMapper::otherNames(new GedcomParser()->parse("0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n" . $record . "\n0 TRLR\n")['INDI']['I1']));

        $this->assertSame(['nickname Annie/', 'usual Rose/', 'maiden Anna/Former', '- /Alone', 'Stage name Star/'], $names(implode("\n", [
            "1 NAME Anna Rose /Item/\n2 TYPE birth\n2 NICK Annie\n2 _RUFNAME Rose",
            "1 NAME Anna /Former/\n2 TYPE MAIDEN\n2 NICK annie",
            "1 NAME ANNA ROSE /ITEM/\n2 TYPE aka",
            "1 NAME /Alone/\n2 TYPE Unknown",
            "1 NAME Star\n2 TYPE Stage name",
            '1 NAME',
        ])));
        $this->assertSame([], $names('1 NAME Anna /Item/'));
        $this->assertSame([], $names('1 SEX F'));
    }

    private function event(string $record): GedcomNode
    {
        return new GedcomParser()->parse("0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n" . $record . "\n0 TRLR\n")['INDI']['I1']->children[0];
    }

    /** @return list<array{string, string}> */
    public static function paths(): array
    {
        return [
            ['/home/someone/tree/Medias/Photos/item-1.jpg', 'Photos/item-1.jpg'],
            ['C:\\Users\\someone\\Medias\\Photos\\item-1.jpg', 'Photos/item-1.jpg'],
            ['Photos/item-1.jpg', 'Photos/item-1.jpg'],
            ['/elsewhere/item-1.jpg', 'item-1.jpg'],
            ['C:/elsewhere/item-1.jpg', 'item-1.jpg'],
            ['../../Photos/./item-1.jpg', 'Photos/item-1.jpg'],
        ];
    }
}
