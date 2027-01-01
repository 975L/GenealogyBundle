<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;

class GenealogyExtensionTest extends TestCase
{
    private static function extension(): GenealogyExtension
    {
        $translator = new Translator('fr');
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', \dirname(__DIR__, 2) . '/translations/genealogy.fr.xlf', 'fr', 'genealogy');

        return new GenealogyExtension($translator);
    }

    /** @return iterable<string, array{string, string}> */
    public static function dates(): iterable
    {
        yield 'full' => ['26 DEC 1922', '26 décembre 1922'];
        yield 'month' => ['JUN 1955', 'juin 1955'];
        yield 'about' => ['ABT 1850', 'vers 1850'];
        yield 'range' => ['BET 1895 AND 1900', 'entre 1895 et 1900'];
        yield 'open range' => ['FROM 1949', 'à partir de 1949'];
        yield 'period' => ['FROM 1949 TO 1951', 'de 1949 à 1951'];
        yield 'period from a day' => ['FROM 8 JAN 1851 TO 1863', 'du 8 janvier 1851 à 1863'];
        yield 'open period from a day' => ['FROM 8 JAN 1851', 'à partir du 8 janvier 1851'];
        yield 'before the Gregorian reform' => ['1 JAN 1500', '1 janvier 1500'];
        yield 'within the ten days skipped' => ['10 OCT 1582', '10 octobre 1582'];
        yield 'french calendar' => ['@#DFRENCH R@ 3 BRUM 12', '@#DFRENCH R@ 3 BRUM 12'];
    }

    #[DataProvider('dates')]
    public function testDatesAreWrittenInTheReadersLanguage(string $raw, string $expected): void
    {
        $this->assertSame($expected, self::extension()->date(new Event('BIRT')->setDate(GedcomDate::parse($raw)), 'fr'));
    }

    // The dot of the Nordic languages and German, the "de" of Spanish and Portuguese, English keeping the day first
    #[TestWith(['da', '26. december 1922', 'december 1922'])]
    #[TestWith(['de', '26. Dezember 1922', 'Dezember 1922'])]
    #[TestWith(['en', '26 December 1922', 'December 1922'])]
    #[TestWith(['es', '26 de diciembre de 1922', 'diciembre de 1922'])]
    #[TestWith(['fi', '26. joulukuuta 1922', 'joulukuu 1922'])]
    #[TestWith(['pl', '26 grudnia 1922', 'grudzień 1922'])]
    #[TestWith(['pt', '26 de dezembro de 1922', 'dezembro de 1922'])]
    #[TestWith(['bg', "26 декември 1922\u{202f}г.", "декември 1922\u{202f}г."])]
    #[TestWith(['cs', '26. prosince 1922', 'prosinec 1922'])]
    #[TestWith(['el', '26 Δεκεμβρίου 1922', 'Δεκέμβριος 1922'])]
    #[TestWith(['hr', '26. prosinca 1922.', 'prosinac 1922.'])]
    #[TestWith(['hu', '1922. december 26.', '1922. december'])]
    #[TestWith(['lt', '1922 m. gruodžio 26 d.', '1922 m. gruodis'])]
    #[TestWith(['ro', '26 decembrie 1922', 'decembrie 1922'])]
    #[TestWith(['sl', '26. december 1922', 'december 1922'])]
    public function testADateFollowsTheCustomOfItsLanguage(string $locale, string $day, string $month): void
    {
        $written = static fn (string $raw): string => self::extension()->date(new Event('BIRT')->setDate(GedcomDate::parse($raw)), $locale);

        $this->assertSame([$day, $month], [$written('26 DEC 1922'), $written('DEC 1922')]);
    }

    // Polish declines a month without its day after the word before it, a full date being the same everywhere
    #[TestWith(['ABT DEC 1922', 'około grudnia 1922'])]
    #[TestWith(['TO DEC 1922', 'do grudnia 1922'])]
    #[TestWith(['CAL DEC 1922', 'grudzień 1922 (obliczono)'])]
    #[TestWith(['FROM DEC 1922 TO 1930', 'od grudnia 1922 do 1930'])]
    #[TestWith(['AFT DEC 1922', 'po grudniu 1922'])]
    #[TestWith(['BET DEC 1922 AND', 'po grudniu 1922'])]
    #[TestWith(['BEF DEC 1922', 'przed grudniem 1922'])]
    #[TestWith(['BET DEC 1922 AND 1930', 'między grudniem 1922 a 1930'])]
    #[TestWith(['BEF 26 DEC 1922', 'przed 26 grudnia 1922'])]
    public function testAPolishMonthIsDeclined(string $raw, string $expected): void
    {
        $translator = new Translator('pl');
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', \dirname(__DIR__, 2) . '/translations/genealogy.pl.xlf', 'pl', 'genealogy');

        $this->assertSame($expected, new GenealogyExtension($translator)->date(new Event('BIRT')->setDate(GedcomDate::parse($raw))));
    }

    // Languages declining the month behind such a word are given figures instead, a date told alone keeping its month in letters
    #[TestWith(['cs', 'AFT DEC 1922', '12/1922'])]
    #[TestWith(['cs', 'AFT 26 DEC 1922', '26. 12. 1922'])]
    #[TestWith(['el', 'BEF DEC 1922', '12/1922'])]
    #[TestWith(['lt', 'ABT DEC 1922', '1922-12'])]
    #[TestWith(['sl', 'AFT 1922', '1922'])]
    public function testADateIsInFiguresWhereItsMonthWouldBeDeclined(string $locale, string $raw, string $expected): void
    {
        $translator = new Translator($locale);
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['date.after' => '%date%', 'date.before' => '%date%', 'date.about' => '%date%'], $locale, 'genealogy');

        $this->assertSame($expected, new GenealogyExtension($translator)->date(new Event('BIRT')->setDate(GedcomDate::parse($raw))));
    }

    // The day and month of any date, as the card of today heads itself
    public function testTheDayOfADate(): void
    {
        $this->assertSame('26 décembre', self::extension()->day(new \DateTimeImmutable('2026-12-26')));
    }

    // What an event is named: the type of a custom event, translated when Gramps wrote one of its own, the kind of any other, and the family each falls in
    public function testTheLabelAndFamilyOfAnEvent(): void
    {
        $extension = self::extension();

        $this->assertSame('Baptême civil', $extension->label(new Event('EVEN')->setType('Baptême civil')));
        $this->assertSame('Cause du décès', $extension->label(new Event('EVEN')->setType('Cause Of Death')));
        $this->assertSame('Événement', $extension->label(new Event('EVEN')));
        $this->assertSame('Service militaire', $extension->label(new Event('_MILT')->setType('Navy')));
        $this->assertSame(['birth', 'union', 'death', 'work', 'home', 'military', 'other'], array_map(Event::groupOf(...), ['BAPM', 'DIV', 'BURI', 'OCCU', 'RESI', '_MILT', 'EVEN']));
    }

    // The kind of another name translated, one the software names in its own words as written, and the name written as the first one
    public function testAnotherName(): void
    {
        $extension = self::extension();
        $name = static fn (?string $type): array => ['type' => $type, 'givenNames' => 'Anna', 'surname' => 'Item'];

        $this->assertSame(['Nom de naissance', 'Autre nom', 'Stage name'], array_map(static fn (?string $type): string => $extension->nameLabel($name($type)), ['birth', null, 'Stage name']));
        $this->assertSame('Anna ITEM', $extension->otherName($name(null)));
    }

    // The day and month of an event the agenda holds, none for a date partly known or qualified, nor for a kind the agenda leaves out
    public function testTheDayAnAgendaHolds(): void
    {
        $extension = self::extension();

        $this->assertSame('26 décembre', $extension->agendaDay(new Event('BIRT')->setDate(GedcomDate::parse('26 DEC 1922'))));
        $this->assertNull($extension->agendaDay(new Event('BIRT')->setDate(GedcomDate::parse('DEC 1922'))));
        $this->assertNull($extension->agendaDay(new Event('BIRT')->setDate(GedcomDate::parse('ABT 26 DEC 1922'))));
        $this->assertNull($extension->agendaDay(new Event('OCCU')->setDate(GedcomDate::parse('26 DEC 1922'))));
    }

    // What follows a name everywhere: the life span and the id, the id alone when no date is known
    public function testDetails(): void
    {
        $extension = self::extension();

        $this->assertSame('26/12/1922 – 2006 · I5', $extension->details(new Person('I5')->setLifeSpan(1922, 2006, true)->setLifeDates('1922-12-26', null)));
        $this->assertSame('I4', $extension->details(new Person('I4')));
    }

    public function testLifeSpans(): void
    {
        $extension = self::extension();

        $this->assertSame('1922 – 2006', $extension->years(new Person('I1')->setLifeSpan(1922, 2006, true)));
        $this->assertSame('1970', $extension->years(new Person('I2')->setLifeSpan(1970, null, false)));
        $this->assertSame('? – 1850', $extension->years(new Person('I3')->setLifeSpan(null, 1850, true)));
        $this->assertSame('26/12/1922 – 2006', $extension->years(new Person('I5')->setLifeSpan(1922, 2006, true)->setLifeDates('1922-12-26', null)));
        $this->assertSame('? – 06/05/1850', $extension->years(new Person('I6')->setLifeSpan(null, 1850, true)->setLifeDates(null, '1850-05-06')));
        $this->assertSame('', $extension->years(new Person('I4')));
        $this->assertSame('v. 04/1850 – 1850/1860', $extension->years(new Person('I7')->setLifeSpan(1850, 1850, true)->setLifeDates('about 1850-04', 'between 1850 1860')));
    }
}
