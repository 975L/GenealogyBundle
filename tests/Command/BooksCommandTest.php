<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Command;

use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Command\BooksCommand;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

// The books of every person are drawn once, a second run drawing nothing, and the previews of their documents asked for each time
#[RequiresPhpExtension('pdo_sqlite')]
class BooksCommandTest extends BookTestCase
{
    private string $folder;

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // Every person of the tree gets a book, a member exploring the sheets of the others too, the people tied to an account first
    public function testTheBooksOfEveryPersonAreDrawnOnceTheTiedPeopleFirst(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $xrefs = $this->entityManager->createQueryBuilder()->select('p.xref')->from(Person::class, 'p')->getQuery()->getSingleColumnResult();
        $tied = end($xrefs);
        $this->entityManager->persist(new Account()->setUserId(1)->setXref($tied));
        $this->entityManager->flush();
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->exactly(\count($xrefs)))->method('renderHtml')->willReturn('%PDF-item-1');
        $store = $this->bookStore($pdfGenerator, $this->folder);
        $asked = [];
        $previewStore = $this->createStub(PreviewStore::class);
        $previewStore->method('get')->willReturnCallback(static function (string $kind, string $xref) use (&$asked): null {
            $asked[] = $xref;

            return null;
        });
        $tester = new CommandTester(new BooksCommand($this->entityManager, $store, $previewStore, $this->createStub(GedcomStore::class)));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString(\count($xrefs) . ' books ready', $tester->getDisplay());
        $this->assertSame($tied, $asked[0]);
        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertCount(\count($xrefs), glob($this->folder . '/I*.pdf') ?: []);
    }

    // A book failing ahead is left to the next run without showing the member a failure, an account tied to nobody skipped
    public function testAFailureAheadIsForgotten(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $this->entityManager->persist(new Account()->setUserId(1)->setXref('I1'));
        $this->entityManager->persist(new Account()->setUserId(2)->setXref(''));
        $this->entityManager->flush();
        $pdfGenerator = $this->createStub(PdfGeneratorInterface::class);
        $pdfGenerator->method('renderHtml')->willThrowException(new \RuntimeException('item-1'));
        $store = $this->bookStore($pdfGenerator, $this->folder);
        $tester = new CommandTester(new BooksCommand($this->entityManager, $store, $this->createStub(PreviewStore::class), $this->createStub(GedcomStore::class)));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('I1: item-1', $tester->getDisplay());
        $this->assertStringContainsString('0 books ready', $tester->getDisplay());
        $this->assertNull($store->step('I1'));
        $this->assertFileDoesNotExist($this->folder . '/.step');
    }

    // A newer import arriving during the run stops it after the book being drawn, the rest left to the next run on the new tree
    public function testARunOvertakenByANewerImportStops(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->willReturn('%PDF-item-1');
        $previewStore = $this->createStub(PreviewStore::class);
        $previewStore->method('get')->willReturnCallback(function (): null {
            if ([] === $this->entityManager->getRepository(ImportLog::class)->findAll()) {
                $this->entityManager->persist(new ImportLog('item-1', ['people' => 1]));
                $this->entityManager->flush();
            }

            return null;
        });
        $tester = new CommandTester(new BooksCommand($this->entityManager, $this->bookStore($pdfGenerator, $this->folder), $previewStore, $this->createStub(GedcomStore::class)));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('newer tree arrived', $tester->getDisplay());
        $this->assertStringContainsString('1 books ready', $tester->getDisplay());
    }

    // A GEDCOM dropped while the books are drawn stops the run, the scheduler importing it only once the run ends
    public function testARunOvertakenByADroppedGedcomStops(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $pdfGenerator = $this->createMock(PdfGeneratorInterface::class);
        $pdfGenerator->expects($this->once())->method('renderHtml')->willReturn('%PDF-item-1');
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('getDropped')->willReturnOnConsecutiveCalls(null, '/inbox/item-1.ged');
        $tester = new CommandTester(new BooksCommand($this->entityManager, $this->bookStore($pdfGenerator, $this->folder), $this->createStub(PreviewStore::class), $gedcomStore));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('newer tree arrived', $tester->getDisplay());
        $this->assertStringContainsString('1 books ready', $tester->getDisplay());
    }
}
