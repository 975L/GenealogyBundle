<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Command;

use c975L\GenealogyBundle\Command\PrepareCommand;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The inbox imported, then the thumbnails and the books prepared once after each import or drop, again with --all, never while another preparation runs
#[RequiresPhpExtension('pdo_sqlite')]
class PrepareCommandTest extends TestCase
{
    /** @var list<string> */
    private array $ran = [];

    private EntityManager $entityManager;

    private LockFactory $lockFactory;

    private PreparationRequest $preparationRequest;

    private CommandTester $tester;

    private ?ImportReport $dropped = null;

    private TagAwareAdapter $treeCache;

    private bool $refused = false;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
        $this->lockFactory = new LockFactory(new InMemoryStore());
        $application = new Application();
        foreach (['c975l:genealogy:thumbnails', 'c975l:genealogy:books'] as $name) {
            $application->addCommand($this->recording($name));
        }
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('importDropped')->willReturnCallback(fn (): ?ImportReport => $this->refused ? throw new InvalidGedcomException('Not a GEDCOM.') : $this->dropped);
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), $this->lockFactory);
        $this->treeCache = new TagAwareAdapter(new ArrayAdapter());
        $application->addCommand(new PrepareCommand($gedcomStore, $this->entityManager, new ArrayAdapter(), $this->preparationRequest, new TreeCacheInvalidator($this->treeCache)));
        $this->tester = new CommandTester($application->find('c975l:genealogy:prepare'));
    }

    // A whole preparation forgets what the pages and books kept of the tree, a preparation after an import leaving it to the import
    public function testAWholePreparationForgetsTheCachedTree(): void
    {
        $this->import();
        $this->tester->execute([]);
        $kept = static fn (TagAwareAdapter $cache): bool => $cache->getItem('item-1')->isHit();
        $item = $this->treeCache->getItem('item-1')->set('cached')->tag(TreeCacheInvalidator::CACHE_TAG);
        $this->treeCache->save($item);

        $this->import();
        $this->tester->execute([]);
        $this->assertTrue($kept($this->treeCache));
        $this->tester->execute(['--all' => true]);
        $this->assertFalse($kept($this->treeCache));
    }

    public function testEachImportIsPreparedOnce(): void
    {
        $this->tester->execute([]);
        $this->assertSame([], $this->ran);

        $this->import();
        $this->tester->execute([]);
        $this->assertSame(['c975l:genealogy:thumbnails', 'c975l:genealogy:books'], $this->ran);
        $this->tester->execute([]);
        $this->assertCount(2, $this->ran);

        $this->tester->execute(['--all' => true]);
        $this->assertCount(4, $this->ran);
        $this->import();
        $this->tester->execute([]);
        $this->assertCount(6, $this->ran);
    }

    // An unchanged GEDCOM dropped with new media still has their thumbnails drawn
    public function testADropIsPreparedEvenUnchanged(): void
    {
        $this->import();
        $this->tester->execute([]);
        $this->dropped = new ImportReport(['people' => 1], 0, true);

        $this->tester->execute([]);

        $this->assertCount(4, $this->ran);
    }

    // A refused file is told, and what was imported before is still prepared
    public function testARefusedDropIsToldAndThePreparationGoesOn(): void
    {
        $this->import();
        $this->refused = true;

        $this->tester->execute([]);

        $this->assertStringContainsString('Not a GEDCOM.', $this->tester->getDisplay());
        $this->assertCount(2, $this->ran);
    }

    // A whole preparation asked for (genealogy_prepare) runs once at the next run, as --all would; one asked while a preparation runs waits for the next
    public function testAPreparationAskedForRunsOnce(): void
    {
        $this->import();
        $this->tester->execute([]);
        $this->preparationRequest->ask();
        $this->assertTrue($this->preparationRequest->isAsked());

        $this->tester->execute([]);
        $this->assertCount(4, $this->ran);
        $this->assertFalse($this->preparationRequest->isAsked());
        $this->tester->execute([]);
        $this->assertCount(4, $this->ran);

        $lock = $this->preparationRequest->lock();
        $lock->acquire();
        $this->assertTrue($this->preparationRequest->isRunning());
        $this->preparationRequest->ask();
        $this->tester->execute([]);
        $lock->release();
        $this->assertFalse($this->preparationRequest->isRunning());
        $this->tester->execute([]);
        $this->assertCount(6, $this->ran);
    }

    public function testNothingRunsBesideAnotherPreparation(): void
    {
        $this->import();
        $lock = $this->lockFactory->createLock('c975l-genealogy-prepare');
        $lock->acquire();

        $this->tester->execute([]);

        $this->assertSame([], $this->ran);
        $this->assertStringContainsString('already running', $this->tester->getDisplay());
    }

    private function import(): void
    {
        $this->entityManager->persist(new ImportLog(bin2hex(random_bytes(8)), ['people' => 1]));
        $this->entityManager->flush();
    }

    private function recording(string $name): Command
    {
        $ran = &$this->ran;

        return new class ($name, $ran) extends Command {
            /** @param list<string> $ran */
            public function __construct(string $name, private array &$ran)
            {
                parent::__construct($name);
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $this->ran[] = (string) $this->getName();

                return Command::SUCCESS;
            }
        };
    }
}
