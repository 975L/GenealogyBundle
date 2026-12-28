<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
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
        $ics = new TreeCalendar($this->entityManager, TestTwig::personUrls(), TestTwig::translator())->ics();
        $unfolded = str_replace("\r\n ", '', $ics);

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('X-WR-CALNAME:Généalogie', $unfolded);
        $this->assertStringContainsString('SUMMARY:Naissance Henri MARTIN (1921)', $unfolded);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20000403\r\nDTEND;VALUE=DATE:20000404\r\nRRULE:FREQ=YEARLY", $unfolded);
        $this->assertStringContainsString('SUMMARY:Mariage Paul MARTIN & Anne PETIT (1978)', $unfolded);
        // Each event known to the calendars subscribed under the uid of its people, kept whatever id the next file gives them
        $this->assertStringContainsString('UID:' . $this->uid('I8') . '-birt-', $unfolded);
        $this->assertStringContainsString('DESCRIPTION:https://example.test/genealogy_person/' . $this->uid('I6') . '\\nhttps://example.test/genealogy_person/' . $this->uid('I7'), $unfolded);
        $this->assertStringContainsString('LOCATION:Grenoble\\, France', $unfolded);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, \strlen($line));
        }
    }

    // The addresses are those of the application once it gives its own
    public function testTheAddressesAreThoseOfTheApplication(): void
    {
        $personUrlProvider = $this->createStub(PersonUrlProviderInterface::class);
        $personUrlProvider->method('url')->willReturnCallback(static fn (Person $person): string => 'https://example.test/' . $person->getXref());

        $ics = new TreeCalendar($this->entityManager, $personUrlProvider, TestTwig::translator())->ics();

        $this->assertStringContainsString('DESCRIPTION:https://example.test/I6\\nhttps://example.test/I7', str_replace("\r\n ", '', $ics));
        $this->assertStringNotContainsString('genealogy_person', $ics);
    }

    // A month or a day of the year picked out, the years in order, and the couple of a marriage both named
    public function testAMonthAndADay(): void
    {
        $calendar = new TreeCalendar($this->entityManager, TestTwig::personUrls(), TestTwig::translator());

        $april = $calendar->of(4);
        $this->assertNotEmpty($april);
        foreach ($april as $event) {
            $this->assertSame(4, $event->getMonth());
        }
        $this->assertSame(['I8'], array_map(static fn ($person): string => $person->getXref(), TreeCalendar::people($calendar->of(4, 3)[0])));
        $this->assertSame([], $calendar->of(2, 30));
        foreach ($calendar->of() as $event) {
            if ('MARR' === $event->getKind()) {
                $this->assertCount(2, TreeCalendar::people($event));
            }
        }
    }
}
