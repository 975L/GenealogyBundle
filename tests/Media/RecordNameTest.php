<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Media\RecordName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// What the name of a file tells: its people, the record it is a page of, the civil record it names and its title
class RecordNameTest extends TestCase
{
    public function testTheIdsClosingAName(): void
    {
        $this->assertSame(['I1', 'I2'], RecordName::ids('Records/SampleJohn-ExampleMary-MarriageRecord-I1-I2.jpg'));
        $this->assertSame([], RecordName::ids('Records/item-1.jpg'));
    }

    // The pages and the PDF of one record share its name, the day of a date being no page
    public function testThePagesOfARecordShareItsName(): void
    {
        $this->assertSame('Records/Item-Record-I1', RecordName::record('Records/Item-Record-2-I1.jpg'));
        $this->assertSame('Records/Item-Record-I1', RecordName::record('Records/Item-Record-Verso-I1.jpg'));
        $this->assertSame('Records/Item-Record-I1', RecordName::record('Records/Item-Record-I1.pdf'));
        $this->assertSame('Records/Item-1850-12-03-I1', RecordName::record('Records/Item-1850-12-03-I1.pdf'));
        $this->assertSame('Records/Item-1850-12', RecordName::record('Records/Item-1850-12.pdf'));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function kinds(): iterable
    {
        yield 'a French birth' => ['ActeNaissance', 'birth'];
        yield 'a title written by hand' => ['Acte de décès', 'death'];
        yield 'a multilingual extract' => ['ActeNaissancePlurilingue', 'birth'];
        yield 'an English marriage' => ['MarriageCertificate', 'marriage'];
        yield 'a Spanish baptism' => ['Partida de bautismo', 'baptism'];
        yield 'a burial' => ["Acte d'inhumation", 'burial'];
        yield 'a marriage contract' => ['ContratMariage', null];
        yield 'another document' => ['Letter', null];
    }

    #[DataProvider('kinds')]
    public function testTheCivilRecordNamed(string $text, ?string $kind): void
    {
        $this->assertSame($kind, RecordName::kind($text));
    }

    public function testAPlainRecordSaysNothingMore(): void
    {
        $this->assertTrue(RecordName::isPlain('Acte naissance'));
        $this->assertFalse(RecordName::isPlain('Acte naissance plurilingue'));
        $this->assertFalse(RecordName::isPlain('Marriage certificate'));
        $this->assertFalse(RecordName::isPlain('2008'));
    }

    public function testTheWordsOnceThePeopleAreTakenOff(): void
    {
        $this->assertSame(['Family booklet', 'Original', '01/07/2000'], RecordName::words('Records/SampleJohn-ExampleMary-FamilyBooklet-Original-2000-07-01-I1-I2.pdf', ['Sample', 'Example']));
        $this->assertSame([], RecordName::words('Photos/SampleJohn-I1.jpg', ['Sample']));
        $this->assertSame(['Item'], RecordName::words('Photos/Item-1.jpg', ['', 'Sample']));
    }
}
