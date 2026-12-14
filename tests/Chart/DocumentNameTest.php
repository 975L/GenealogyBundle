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
use PHPUnit\Framework\TestCase;

// The documents named after whose they are, the id last, whatever a name holds or lacks
class DocumentNameTest extends TestCase
{
    public function testTheNamesKeepTheIdLast(): void
    {
        $person = new Person('I1')->setName('Émile Jean-Paul', "D'ARC LE GRAND");
        $unknown = new Person('I2')->setName('', '');

        $this->assertSame('DArcLeGrandEmileJeanPaul-Roue-I1.pdf', DocumentName::of(ChartStore::WHEEL, $person));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Roue-A4-I1.pdf', DocumentName::of(ChartStore::WHEEL_SHEETS, $person));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Documents-I1.zip', DocumentName::archive($person));
        $this->assertSame('Livre-I2.pdf', DocumentName::of(ChartStore::BOOK, $unknown));
        $this->assertSame('DArcLeGrandEmileJeanPaul-Implexe-F1.pdf', DocumentName::union(new Family('F1')->setSpouses($person, null)));
        // An id may hold anything but "@" and "/"
        $this->assertSame('Livre-I_2.pdf', DocumentName::of(ChartStore::BOOK, new Person('I 2')->setName('', '')));
    }
}
