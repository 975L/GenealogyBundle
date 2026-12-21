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
use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Command\BooksCommand;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

// The charts of the application and the previews of every person are drawn, the members' people first, a failure told and left to the next run, a newer tree stopping the run
#[RequiresPhpExtension('pdo_sqlite')]
class BooksCommandTest extends BookTestCase
{
    // Every person of the tree gets the charts of the application and the previews, a member exploring the sheets of the others too, the people tied to an account first
    public function testTheChartsOfEveryPersonAreDrawnTheTiedPeopleFirst(): void
    {
        $uids = $this->entityManager->createQueryBuilder()->select('p.uid')->from(Person::class, 'p')->getQuery()->getSingleColumnResult();
        $tied = end($uids);
        $this->entityManager->persist(new Account()->setUserId(1)->setUid($tied));
        $this->entityManager->flush();
        $asked = [];
        $previewStore = $this->createStub(PreviewStore::class);
        $previewStore->method('kinds')->willReturn([ChartStore::WHEEL]);
        $previewStore->method('get')->willReturnCallback(static function (string $kind, string $uid) use (&$asked): null {
            $asked[] = $uid;

            return null;
        });
        $drawn = [];
        $chartStore = $this->chartStore($drawn);
        $tester = new CommandTester(new BooksCommand($this->entityManager, $previewStore, $this->createStub(GedcomStore::class), $chartStore));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString(\count($uids) . ' people ready', $tester->getDisplay());
        $this->assertEqualsCanonicalizing($uids, $drawn['item-1']);
        $this->assertSame($tied, $asked[0]);
        $this->assertCount(\count($uids), $asked);
    }

    // A chart failing ahead is told and left to the next run, an account tied to nobody skipped
    public function testAFailureIsToldAndLeftToTheNextRun(): void
    {
        $uid = TestEntityManager::person($this->entityManager, 'I1')->getUid();
        $this->entityManager->persist(new Account()->setUserId(1)->setUid($uid));
        $this->entityManager->persist(new Account()->setUserId(2)->setUid(''));
        $this->entityManager->flush();
        $chartStore = $this->createStub(ChartStore::class);
        $chartStore->method('added')->willReturn([new PersonChart('item-1', 'item', 'item_1', 'item_route', 'label.item_1')]);
        $chartStore->method('get')->willReturnCallback(static fn (string $kind, string $person): ?string => $uid === $person ? throw new \RuntimeException('item-1') : null);
        $tester = new CommandTester(new BooksCommand($this->entityManager, $this->createStub(PreviewStore::class), $this->createStub(GedcomStore::class), $chartStore));
        $people = \count($this->entityManager->getRepository(Person::class)->findAll());

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString($uid . ': item-1', $tester->getDisplay());
        $this->assertStringContainsString(($people - 1) . ' people ready', $tester->getDisplay());
    }

    // A newer import arriving during the run stops it after the person being drawn, the rest left to the next run on the new tree
    public function testARunOvertakenByANewerImportStops(): void
    {
        $drawn = [];
        $chartStore = $this->chartStore($drawn, function (): void {
            if ([] === $this->entityManager->getRepository(ImportLog::class)->findAll()) {
                $this->entityManager->persist(new ImportLog('item-1', ['people' => 1]));
                $this->entityManager->flush();
            }
        });
        $tester = new CommandTester(new BooksCommand($this->entityManager, $this->createStub(PreviewStore::class), $this->createStub(GedcomStore::class), $chartStore));

        $this->assertOvertaken($tester, $drawn);
    }

    // A GEDCOM dropped while the charts are drawn stops the run, the scheduler importing it only once the run ends
    public function testARunOvertakenByADroppedGedcomStops(): void
    {
        $drawn = [];
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('getDropped')->willReturnOnConsecutiveCalls(null, '/inbox/item-1.ged');
        $tester = new CommandTester(new BooksCommand($this->entityManager, $this->createStub(PreviewStore::class), $gedcomStore, $this->chartStore($drawn)));

        $this->assertOvertaken($tester, $drawn);
    }

    // A ChartStore adding one chart, noting who it is drawn for, a step run at each drawing
    /** @param array<string, list<string>> $drawn */
    private function chartStore(array &$drawn, ?\Closure $step = null): ChartStore
    {
        $chartStore = $this->createStub(ChartStore::class);
        $chartStore->method('added')->willReturn([new PersonChart('item-1', 'item', 'item_1', 'item_route', 'label.item_1')]);
        $chartStore->method('get')->willReturnCallback(static function (string $kind, string $uid) use (&$drawn, $step): null {
            $drawn[$kind][] = $uid;
            $step?->__invoke();

            return null;
        });

        return $chartStore;
    }

    // The run stopped after the first person, telling a newer tree arrived
    /** @param array<string, list<string>> $drawn */
    private function assertOvertaken(CommandTester $tester, array &$drawn): void
    {
        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('newer tree arrived', $tester->getDisplay());
        $this->assertStringContainsString('1 people ready', $tester->getDisplay());
        $this->assertCount(1, $drawn['item-1']);
    }
}
