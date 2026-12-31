<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;

// The documents named after whose they are, the id last, whatever a name holds or lacks
class DocumentNameTest extends TestCase
{
    public function testTheNamesKeepTheIdLast(): void
    {
        $name = new DocumentName(TestTwig::translator());
        $person = new Person('I1')->setName('Émile Jean-Paul', "D'ARC LE GRAND");
        $unknown = new Person('I2')->setName('', '');

        $this->assertSame('DArcLeGrandEmileJeanPaul-Roue-I1.pdf', $name->of(ChartStore::WHEEL, $person));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Roue-A4-I1.pdf', $name->of(ChartStore::WHEEL_SHEETS, $person));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Documents-I1.zip', $name->archive($person));
        $this->assertSame('Roue-I2.pdf', $name->titled('wheel', $unknown));
        $this->assertSame('Roue-A4-I2.pdf', $name->titled('wheel-a4', $unknown));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Implexe-F1.pdf', $name->union(new Family('F1')->setSpouses($person, null)));
        // An id may hold anything but "@" and "/"
        $this->assertSame('Roue-I_2.pdf', $name->of(ChartStore::WHEEL, new Person('I 2')->setName('', '')));
    }

    // What the document is told in the reader's language, every kind having its word in each
    public function testTheNamesFollowTheLanguageOfTheReader(): void
    {
        $translator = TestTwig::translator();
        $locales = array_map(static fn (string $path): string => explode('.', basename($path))[1], glob(\dirname(__DIR__, 2) . '/translations/genealogy.*.xlf') ?: []);
        $this->assertContains('en', $locales);
        foreach ($locales as $locale) {
            $translator->addResource('xlf', \dirname(__DIR__, 2) . '/translations/genealogy.' . $locale . '.xlf', $locale, 'genealogy');
        }
        $name = new DocumentName($translator);
        $person = new Person('I1')->setName('', 'Sample');

        $translator->setLocale('en');
        $this->assertSame('Sample-Wheel-A4-I1.pdf', $name->of(ChartStore::WHEEL_SHEETS, $person));
        $this->assertSame('Sample-CoverSheet-I1.pdf', $name->of(ChartStore::COVER_SHEET, $person));
        $translator->setLocale('es');
        $this->assertSame('Sample-Documentos-I1.zip', $name->archive($person));
        foreach ($locales as $locale) {
            $translator->setLocale($locale);
            foreach (ChartStore::KINDS as $kind) {
                $this->assertStringNotContainsString('ChartFile', $name->of($kind, $person));
            }
            $this->assertStringNotContainsString('ChartFile', $name->union(new Family('F1')->setSpouses($person, null)));
        }
    }
}
