<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Gedcom\GedcomDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GedcomDateTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, ?string, bool}> */
    public static function dates(): iterable
    {
        yield 'full' => ['26 DEC 1922', '1922-12-26', null, true];
        yield 'month' => ['DEC 1922', '1922-12-00', null, false];
        yield 'year' => ['1922', '1922-00-00', null, false];
        yield 'about' => ['ABT 1850', '1850-00-00', 'about', false];
        yield 'before' => ['BEF 1666', '1666-00-00', 'before', false];
        yield 'range' => ['BET 1850 AND 1860', '1850-00-00', 'between', false];
        yield 'period' => ['FROM 3 MAR 1900 TO 1910', '1900-03-03', 'from', false];
        yield 'dual year' => ['11 FEB 1731/32', '1731-02-11', null, true];
        yield 'phrase' => ['INT 1900 (about the war)', '1900-00-00', 'interpreted', false];
        yield 'french calendar' => ['@#DFRENCH R@ 3 BRUM 12', null, null, false];
        yield 'words only' => ['unknown', null, null, false];
        yield 'impossible day' => ['45 JAN 1850', '1850-01-00', null, false];
        yield 'leap day' => ['29 FEB 1900', '1900-02-00', null, false];
    }

    #[DataProvider('dates')]
    public function testParse(string $value, ?string $sortKey, ?string $qualifier, bool $complete): void
    {
        $date = GedcomDate::parse($value);

        $this->assertNotNull($date);
        $this->assertSame($value, $date->raw);
        $this->assertSame($sortKey, $date->sortKey());
        $this->assertSame($qualifier, $date->qualifier);
        $this->assertSame($complete, $date->isComplete());
    }

    // A day without its month says nothing, an empty value is no date
    public function testEmptyValuesAndLoneDays(): void
    {
        $this->assertNull(GedcomDate::parse(null));
        $this->assertNull(GedcomDate::parse('  '));
        $this->assertNull(GedcomDate::parse('12 1900')?->day);
    }
}
