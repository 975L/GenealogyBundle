<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\SheetGrid;
use c975L\GenealogyBundle\Chart\WheelPrint;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Tests\Fixtures\PdfText;
use c975L\GenealogyBundle\Tests\Fixtures\TestPrintStyle;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// A wheel printed, then the sheets to print again once the tree has changed
class WheelPrintTest extends TestCase
{
    // The print of a wheel, read back as an application keeps it
    private function print(Person $person, ?WheelPrint $former = null): WheelPrint
    {
        $print = TestTwig::wheelPdf()->print($person, $former);
        $this->assertInstanceOf(WheelPrint::class, $print);

        return WheelPrint::fromArray(json_decode((string) json_encode($print->toArray()), true));
    }

    // The ancestor at a Sosa number of a tree
    private function ancestor(Person $root, int $number): Person
    {
        $person = $root;
        foreach (str_split(substr(decbin($number), 1)) as $side) {
            $person = '0' === $side ? $person->getFather() : $person->getMother();
            $this->assertInstanceOf(Person::class, $person);
        }

        return $person;
    }

    // A tree that did not change prints the very same sheets, whether it follows a former print or not
    public function testAnUnchangedTreePrintsTheSameSheets(): void
    {
        $print = $this->print(ChartFixture::tree());

        $this->assertEquals($print, $this->print(ChartFixture::tree(), $print));
        $this->assertSame([], $this->print(ChartFixture::tree(), $print)->changedSince($print));
        $this->assertNull(TestTwig::wheelPdf()->changes(ChartFixture::tree(), $print));
    }

    // What the tree becomes, by the change made to it
    /** @return iterable<string, array{\Closure(self, Person): mixed}> */
    public static function changes(): iterable
    {
        yield 'parents added at the end of the line' => [static fn (self $test, Person $root) => ChartFixture::parents($test->ancestor($root, 256), ChartFixture::person('new-f', Sex::Male), ChartFixture::person('new-m', Sex::Female))];
        yield 'a branch added on the mother side' => [static fn (self $test, Person $root) => ChartFixture::parents($test->ancestor($root, 7), ChartFixture::person('new-f', Sex::Male), ChartFixture::person('new-m', Sex::Female))];
        yield 'a second parent beside a printed one' => [static fn (self $test, Person $root) => ChartFixture::parents($test->ancestor($root, 4), $test->ancestor($root, 8), ChartFixture::person('new-m', Sex::Female))];
        yield 'a name corrected' => [static fn (self $test, Person $root) => $test->ancestor($root, 32)->setName('Corrected', 'Corrected')];
        yield 'an ancestor gone' => [static fn (self $test, Person $root) => ChartFixture::parents($test->ancestor($root, 64), null, null)];
    }

    // A change asks for some sheets, and once they are printed nothing more, nor does the wheel move again
    #[DataProvider('changes')]
    public function testAChangeIsPrintedOnce(\Closure $change): void
    {
        $former = $this->print(ChartFixture::tree());
        $root = ChartFixture::tree();
        $change($this, $root);

        $print = $this->print($root, $former);
        $this->assertNotSame([], $print->changedSince($former));
        $this->assertEquals($print, $this->print($root, $print));
        $this->assertNull(TestTwig::wheelPdf()->changes($root, $print));
    }

    // Parents added at the end of a line leave the angles printed, and most of the sheets, as they were
    public function testParentsAddedLeaveTheOtherSheets(): void
    {
        $former = $this->print(ChartFixture::tree());
        $root = ChartFixture::tree();
        ChartFixture::parents($this->ancestor($root, 256), ChartFixture::person('new-f', Sex::Male), null);
        $print = $this->print($root, $former);

        foreach ($former->spans as $number => $span) {
            $this->assertEqualsWithDelta($span, $print->spans[$number], 1e-12);
        }
        $this->assertLessThan($print->grid->count(), \count($print->changedSince($former)));
    }

    // The file of the changes is the plan and the sheets to print again, nothing else
    public function testTheChangesArePrintedAlone(): void
    {
        $former = $this->print(ChartFixture::tree());
        $root = ChartFixture::tree();
        $this->ancestor($root, 256)->setName('Corrected', 'Corrected');
        $changed = $this->print($root, $former)->changedSince($former);
        $pdf = (string) TestTwig::wheelPdf()->changes($root, $former);

        PdfText::assertReadable($pdf);
        $this->assertStringContainsString('/Count ' . (\count($changed) + 1) . ' ', PdfText::of($pdf));
        $this->assertStringContainsString('CORRECTED', PdfText::of($pdf));
    }

    // A name in letters Helvetica lacks is printed in the embedded font, on the sheets and in the legend
    public function testANameHelveticaLacksIsPrintedInFull(): void
    {
        $former = $this->print(ChartFixture::tree());
        $root = ChartFixture::tree();
        $this->ancestor($root, 8)->setName('Łukasz', 'Żółć');
        $pdf = (string) TestTwig::wheelPdf()->changes($root, $former);

        PdfText::assertReadable($pdf);
        $this->assertStringContainsString('+DejaVuSans', PdfText::of($pdf));
        $this->assertStringContainsString(' <0141>', PdfText::of($pdf));
    }

    // Two names Helvetica prints with the same question marks are told apart, on the sheet of the ancestor and on that of the legend
    public function testTwoNamesHelveticaConfusesAreTwoPrints(): void
    {
        [$first, $second] = [ChartFixture::tree(), ChartFixture::tree()];
        $this->ancestor($first, 8)->setName('Ł', 'SAME');
        $this->ancestor($second, 8)->setName('Ż', 'SAME');

        $this->assertSame(['A2', 'A4'], $this->print($second)->changedSince($this->print($first)));
    }

    // A style chosen since the print changes no sheet
    public function testTheColoursOfAStyleChangeNoSheet(): void
    {
        $former = $this->print(ChartFixture::tree());

        $this->assertNull(TestTwig::wheelPdf(printStyle: new TestPrintStyle('blue'))->changes(ChartFixture::tree(), $former));
    }

    // A wheel holding on one A4 page has no sheets to compare
    public function testAWheelOnOnePageHasNoPrint(): void
    {
        $this->assertNull(TestTwig::wheelPdf()->print(ChartFixture::person('a')));
    }

    // The sheets that appeared or were blanked are to print again, in the order of the grid
    public function testTheSheetsAreComparedByName(): void
    {
        $grid = new SheetGrid(120, 120, 100, 100, 0, 0, [0, 1], [0, 1]);
        $print = static fn (array $sheets): WheelPrint => new WheelPrint([], [0, 0, 200, 200], $grid, $sheets);

        $this->assertSame(['B1', 'A2', 'B2'], $print(['A1' => 'a', 'B2' => 'c', 'A2' => 'd'])->changedSince($print(['A1' => 'a', 'B1' => 'b', 'B2' => 'b'])));
    }
}
