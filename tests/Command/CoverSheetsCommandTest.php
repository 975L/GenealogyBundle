<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Command;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Command\CoverSheetsCommand;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

// The cover sheets gathered in a folder, those of the people named or of everyone holding a civil record
#[RequiresPhpExtension('pdo_sqlite')]
class CoverSheetsCommandTest extends TestCase
{
    private EntityManager $entityManager;
    private string $folder;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->folder = sys_get_temp_dir() . '/genealogy-sheets-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    private function tester(): CommandTester
    {
        $store = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder . '/prints');

        return new CommandTester(new CoverSheetsCommand($this->entityManager, TestTwig::personRecords($this->entityManager), $store, new DocumentName(TestTwig::translator())));
    }

    public function testThePeopleNamed(): void
    {
        $tester = $this->tester();

        $this->assertSame(Command::SUCCESS, $tester->execute(['folder' => $this->folder . '/out', 'xrefs' => ['I1', 'I2', 'I1']]));
        $this->assertCount(2, glob($this->folder . '/out/*.pdf') ?: []);
        $this->assertFileExists($this->folder . '/out/MartinLouis-Garde-I1.pdf');
    }

    public function testEveryoneHoldingARecordOtherwise(): void
    {
        $this->entityManager->persist($media = new Media('O1')->setPath('Records/MartinLouis-ActeNaissance-I1.pdf'));
        TestEntityManager::person($this->entityManager, 'I1')->replaceMedia([$media]);
        $this->entityManager->flush();

        $this->assertSame(Command::SUCCESS, $this->tester()->execute(['folder' => $this->folder . '/out']));
        $this->assertSame([$this->folder . '/out/MartinLouis-Garde-I1.pdf'], glob($this->folder . '/out/*.pdf'));
    }

    public function testNothingWrittenForSomeoneUnknown(): void
    {
        $tester = $this->tester();

        $this->assertSame(Command::FAILURE, $tester->execute(['folder' => $this->folder . '/out', 'xrefs' => ['I1', 'I999']]));
        $this->assertStringContainsString('I999', $tester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->folder . '/out');
    }
}
