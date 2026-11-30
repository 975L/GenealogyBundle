<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The births, marriages and deaths of a known day, every year, as iCalendar text
#[RequiresPhpExtension('pdo_sqlite')]
class TreeCalendarTest extends BookTestCase
{
    public function testTheEventsComeBackEveryYear(): void
    {
        $ics = new TreeCalendar($this->entityManager, TestTwig::urlGenerator(), TestTwig::translator())->ics();
        $unfolded = str_replace("\r\n ", '', $ics);

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('X-WR-CALNAME:Généalogie', $unfolded);
        $this->assertStringContainsString('SUMMARY:Naissance MARTIN Henri (1921)', $unfolded);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20000403\r\nDTEND;VALUE=DATE:20000404\r\nRRULE:FREQ=YEARLY", $unfolded);
        $this->assertStringContainsString('SUMMARY:Mariage MARTIN Paul & PETIT Anne (1978)', $unfolded);
        $this->assertStringContainsString('DESCRIPTION:https://example.test/genealogy_person/I6\\nhttps://example.test/genealogy_person/I7', $unfolded);
        $this->assertStringContainsString('LOCATION:Grenoble\\, France', $unfolded);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, \strlen($line));
        }
    }
}
