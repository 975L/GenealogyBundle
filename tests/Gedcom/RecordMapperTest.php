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
