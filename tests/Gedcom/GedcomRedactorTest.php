<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\GedcomRedactor;
use PHPUnit\Framework\TestCase;

class GedcomRedactorTest extends TestCase
{
    // The viewers' copy holds the tree but no submitter, address, phone nor e-mail, whatever the level they are written at, nor the address a residence's TYPE holds
    public function testContactDetailsAndTheSubmitterAreLeftOut(): void
    {
        $copy = GedcomRedactor::redact((string) file_get_contents(\dirname(__DIR__) . '/Fixtures/tree.ged'));

        foreach (['SUBM', 'ADDR', 'PHON', 'EMAIL', 'private street', '+00000000', 'Tree Keeper'] as $removed) {
            $this->assertStringNotContainsString($removed, $copy);
        }
        $this->assertStringContainsString("1 RESI\n2 PLAC Town-A", $copy);
        $this->assertSame(['I0001', 'I0002', 'I0003', 'I0004'], array_keys(new GedcomParser()->parse($copy)['INDI']));
    }

    // An ANSI file comes out in UTF-8, and says so
    public function testTheCopyIsWrittenInUtf8(): void
    {
        $copy = GedcomRedactor::redact("0 HEAD\r\n1 CHAR ANSI\r\n0 @I1@ INDI\r\n1 NAME H\xE9l\xE8ne /B/\r\n2 EMAIL a@@b\r\n3 _TYPE home\r\n1 RESI 3 private road\r\n1 SEX F\r\n");

        $this->assertSame("0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n1 NAME Hélène /B/\n1 RESI\n1 SEX F\n", $copy);
    }
}
