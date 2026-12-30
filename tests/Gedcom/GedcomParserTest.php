<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Gedcom\AnselGedcomException;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use PHPUnit\Framework\TestCase;

class GedcomParserTest extends TestCase
{
    /** @return array<string, array<string, \c975L\GenealogyBundle\Gedcom\GedcomNode>> */
    private function records(): array
    {
        return new GedcomParser()->parseFile(\dirname(__DIR__) . '/Fixtures/tree.ged');
    }

    // The header and the submitter describe whoever wrote the file (an address, a phone), never the tree: they are not even kept
    public function testTheHeaderAndTheSubmitterAreLeftOut(): void
    {
        $records = $this->records();

        $this->assertSame(['INDI', 'FAM', 'OBJE', 'SOUR', 'NOTE'], array_keys($records));
        $this->assertSame(['I0001', 'I0002', 'I0003', 'I0004'], array_keys($records['INDI']));
    }

    // CONC continues a value on the same line, CONT on a new one, and "@@" is a literal "@"
    public function testContinuationsAreFoldedAndAtSignsUnescaped(): void
    {
        $note = $this->records()['NOTE']['N0001'];

        $this->assertSame("Went abroad in 1994, writing home every week.\nSecond line, mail: john@example.com", $note->value);
        $this->assertSame([], $note->children);
    }

    // A record's lines nest under the one above them, a pointer read without its "@"
    public function testLinesNestAndPointersAreRead(): void
    {
        $person = $this->records()['INDI']['I0001'];

        $this->assertSame('N48.5', $person->first('BIRT')?->first('PLAC')?->first('MAP')?->valueOf('LATI'));
        $this->assertSame('F0002', $person->first('FAMC')?->pointer());
        $this->assertNull($person->first('BIRT')?->pointer());
        $this->assertCount(1, $person->all('FAMS'));
    }

    // Windows line ends and a byte order mark read the same, an unreadable line skipped
    public function testLineEndsAndByteOrderMark(): void
    {
        $records = new GedcomParser()->parse("\xEF\xBB\xBF0 HEAD\r\n0 @I1@ INDI\r\n1 NAME A /B/\r\nnot a line\r\n1 SEX F\r\n");

        $this->assertSame('A /B/', $records['INDI']['I1']->valueOf('NAME'));
        $this->assertSame('F', $records['INDI']['I1']->valueOf('SEX'));
    }

    // An ANSI export and a UTF-16 one read as UTF-8, rather than every line holding an accent being skipped
    public function testOtherEncodingsAreConverted(): void
    {
        $text = "0 HEAD\n1 CHAR ANSI\n0 @I1@ INDI\n1 NAME H\xE9l\xE8ne /B/\n";
        $this->assertSame('Hélène /B/', new GedcomParser()->parse($text)['INDI']['I1']->valueOf('NAME'));

        $utf16 = "\xFF\xFE" . mb_convert_encoding("0 HEAD\n0 @I1@ INDI\n1 NAME Zoé /B/\n", 'UTF-16LE', 'UTF-8');
        $this->assertSame('Zoé /B/', new GedcomParser()->parse($utf16)['INDI']['I1']->valueOf('NAME'));
    }

    // A text with no header is no GEDCOM, and a record whose id does not fit its column is left out
    public function testNoHeaderThrowsAndLongIdsAreSkipped(): void
    {
        $this->assertSame([], new GedcomParser()->parse("0 HEAD\n0 @" . str_repeat('I', 21) . "@ INDI\n"));

        $this->expectException(InvalidGedcomException::class);
        new GedcomParser()->parse("0 @I1@ INDI\n1 NAME A /B/\n");
    }

    // An ANSEL file is refused rather than imported with its accents garbled, a CHAR line out of the header being no character set
    public function testAnAnselFileIsRefused(): void
    {
        $this->assertArrayHasKey('I1', new GedcomParser()->parse("0 HEAD\n0 @I1@ INDI\n1 CHAR ANSEL\n")['INDI']);

        $this->expectException(AnselGedcomException::class);
        new GedcomParser()->parse("0 HEAD\n1 CHAR ansel\n0 @I1@ INDI\n1 NAME Jos\xE2e /B/\n");
    }

    public function testAMissingFileThrows(): void
    {
        $this->expectException(InvalidGedcomException::class);

        new GedcomParser()->parseFile('/nowhere/tree.ged');
    }

    // Lines nested deeper than GEDCOM allows are refused, each level costing memory
    public function testLinesNestedTooDeepAreRefused(): void
    {
        $this->expectException(InvalidGedcomException::class);

        new GedcomParser()->parse("0 HEAD\n0 @I1@ INDI\n100 NOTE Text\n0 TRLR\n");
    }

    // A file over the limit is refused before it is read in memory
    public function testAFileTooLargeIsRefused(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'gedcom-');
        $handle = fopen($path, 'r+');
        self::assertIsResource($handle);
        ftruncate($handle, GedcomParser::MAX_BYTES + 1);
        fclose($handle);

        try {
            $this->expectException(InvalidGedcomException::class);
            $this->expectExceptionMessage('too large');
            new GedcomParser()->parseFile($path);
        } finally {
            unlink($path);
        }
    }
}
