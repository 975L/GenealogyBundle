<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Command;

use c975L\GenealogyBundle\Command\GedcomImportCommand;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Service\GedcomStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

// The inbox imported from the console: nothing done when it is empty, the counts told otherwise, a refused file a failure
class GedcomImportCommandTest extends TestCase
{
    public function testAnEmptyInboxDoesNothing(): void
    {
        $tester = $this->tester(null);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--inbox' => true]));
        $this->assertStringContainsString('nothing done', $tester->getDisplay());
    }

    public function testTheInboxImportedIsCounted(): void
    {
        $tester = $this->tester(new ImportReport(['people' => 4, 'families' => 2, 'media' => 1, 'sources' => 3, 'places' => 5], 0, false, ['Photos/item-1.jpg']));

        $this->assertSame(Command::SUCCESS, $tester->execute(['--inbox' => true], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]));
        $this->assertStringContainsString('4 people, 2 families, 1 media, 3 sources and 5 places imported', $tester->getDisplay());
        $this->assertStringContainsString('1 media have no file', $tester->getDisplay());
        $this->assertStringContainsString('Photos/item-1.jpg', $tester->getDisplay());
    }

    public function testARefusedFileIsAFailure(): void
    {
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('importDropped')->willThrowException(new InvalidGedcomException('item-1'));
        $tester = new CommandTester(new GedcomImportCommand($gedcomStore));

        $this->assertSame(Command::FAILURE, $tester->execute(['--inbox' => true]));
        $this->assertStringContainsString('item-1', $tester->getDisplay());
    }

    private function tester(?ImportReport $report): CommandTester
    {
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('importDropped')->willReturn($report);
        $gedcomStore->method('getInbox')->willReturn('/inbox');

        return new CommandTester(new GedcomImportCommand($gedcomStore));
    }
}
