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
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Command\PrepareCommand;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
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
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The inbox imported, then the charts of a former import removed and the thumbnails and the books prepared once after each import or drop, again with --all, never while another preparation runs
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

    private bool $failing = false;

    private string $folder;

    private ChartStore $chartStore;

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
        $this->folder = sys_get_temp_dir() . '/genealogy-prepare-' . bin2hex(random_bytes(4));
        $this->chartStore = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]));
        $application->addCommand(new PrepareCommand($gedcomStore, $this->entityManager, new ArrayAdapter(), $this->preparationRequest, new TreeCacheInvalidator($this->treeCache), $this->chartStore, new PreviewStore($this->chartStore, new TestFolders(['thumbnails' => $this->folder . '/thumbnails'])), TestEntityManager::uidBackfill($this->entityManager)));
        $this->tester = new CommandTester($application->find('c975l:genealogy:prepare'));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // The charts of every person, language and union drawn before the last import removed, left right in the folder or under an old name without its language, the drawings of the application left alone
    public function testTheChartsOfAFormerImportAreRemoved(): void
    {
        $this->import();
        $former = $this->chartStore->fingerprint();
        $this->import();
        $current = $this->chartStore->fingerprint();
        $stale = ['roue-I1-fr-' . $former . '.pdf', 'ascendants-a4-I2-en-' . $former . '.pdf', 'implexe-F8-' . $former . '.pdf'];
        $kept = ['I1-' . $former . '.pdf'];
        new Filesystem()->mkdir($this->folder);
        foreach ([...$stale, ...$kept] as $file) {
            touch($this->folder . '/' . $file);
        }

        $this->assertPurged($stale, $kept);
    }

    // The same in the sub-folder of each kind, the drawings of a kind no longer drawn removed whenever they were, with their previews, as the book no application claims, the folders of the application left alone
    public function testTheSubFoldersAndTheRetiredKindsArePurged(): void
    {
        $this->import();
        $former = $this->chartStore->fingerprint();
        $this->import();
        $current = $this->chartStore->fingerprint();
        $stale = ['wheel/I1-fr-' . $former . '.pdf', 'implex/F8-fr-' . $former . '.pdf', 'fiche-I1-fr-' . $current . '.pdf', 'thumbnails/fiche-I1-fr-' . $current . '.webp', 'thumbnails/wheel/I1-' . $current . '.webp', 'book/I1-' . $former . '.pdf', 'thumbnails/book/I1-' . $former . '.webp'];
        $kept = ['wheel/I1-fr-' . $current . '.pdf', 'item/I1-' . $former . '.pdf', 'thumbnails/wheel/I1-fr-' . $former . '.webp'];
        foreach ([...$stale, ...$kept] as $file) {
            new Filesystem()->dumpFile($this->folder . '/' . $file, 'item-1');
        }

        $this->assertPurged($stale, $kept);
    }

    // The previews of the charts named before the languages removed, those named after their language and the previews of the application left alone
    public function testThePreviewsNamedBeforeTheLanguagesAreRemoved(): void
    {
        $this->import();
        $hex = str_repeat('a', 16);
        $stale = ['roue-I1-' . $hex . '.webp', 'ascendants-a4-I2-' . $hex . '.webp', 'sablier-I3-' . $hex . '.jpg'];
        $kept = ['wheel/I1-fr-' . $hex . '.webp', 'ancestors-a4/I2-en-' . $hex . '.webp', 'item/I1-' . $hex . '.webp'];
        new Filesystem()->mkdir(array_map(fn (string $kind): string => $this->folder . '/thumbnails/' . $kind, ['wheel', 'ancestors-a4', 'item']));
        foreach ([...$stale, ...$kept] as $file) {
            touch($this->folder . '/thumbnails/' . $file);
        }

        $this->tester->execute([]);

        foreach ($stale as $file) {
            $this->assertFileDoesNotExist($this->folder . '/thumbnails/' . $file);
        }
        foreach ($kept as $file) {
            $this->assertFileExists($this->folder . '/thumbnails/' . $file);
        }
    }

    // The steps of the drawings stopped midway removed at the end of a successful pass, those of an hour ago and less left to a drawing still running
    public function testTheAbandonedStepsAreRemovedAfterASuccessfulPass(): void
    {
        $this->import();
        $abandoned = ['descendants-a4/chart-item-1.tmp', 'item/chart-item-1.tmp', 'thumbnails/preview-item-1.tmp', 'thumbnails/item/preview-item-1.pdf', 'thumbnails/thumbnail-item-1.tmp'];
        $kept = ['descendants-a4/chart-item-2.tmp', 'thumbnails/preview-item-2.pdf', 'item/I1-' . str_repeat('a', 16) . '.pdf'];
        foreach ([...$abandoned, ...$kept] as $file) {
            new Filesystem()->dumpFile($this->folder . '/' . $file, 'item-1');
        }
        foreach ([...$abandoned, $kept[2]] as $file) {
            touch($this->folder . '/' . $file, time() - 7200);
        }

        $this->failing = true;
        $this->tester->execute([]);
        foreach ($abandoned as $file) {
            $this->assertFileExists($this->folder . '/' . $file);
        }

        $this->failing = false;
        $this->tester->execute([]);
        foreach ($abandoned as $file) {
            $this->assertFileDoesNotExist($this->folder . '/' . $file);
        }
        foreach ($kept as $file) {
            $this->assertFileExists($this->folder . '/' . $file);
        }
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

    // A tree stored before uids gets them from the next run, without waiting for an import, its xref standing in until then
    public function testARunGivesTheUidsAStoredTreeLacks(): void
    {
        TestEntityManager::withSiteTables($this->entityManager);
        $this->entityManager->persist(new Person('I1'));
        $this->entityManager->flush();
        $this->entityManager->createQuery('UPDATE ' . Person::class . ' p SET p.uid = NULL')->execute();
        $this->entityManager->clear();
        $this->assertSame('I1', $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->getUid());
        $this->entityManager->clear();

        $this->tester->execute([]);

        $this->assertTrue(Person::isUid((string) $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->getUid()));
    }

    private function import(): void
    {
        $this->entityManager->persist(new ImportLog(bin2hex(random_bytes(8)), ['people' => 1]));
        $this->entityManager->flush();
    }

    private function recording(string $name): Command
    {
        $ran = &$this->ran;
        $failing = &$this->failing;

        return new class ($name, $ran, $failing) extends Command {
            /** @param list<string> $ran */
            public function __construct(string $name, private array &$ran, private bool &$failing)
            {
                parent::__construct($name);
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $this->ran[] = (string) $this->getName();

                return $this->failing ? Command::FAILURE : Command::SUCCESS;
            }
        };
    }

    // Runs the command, then checks the stale files are gone and the kept ones still there
    /**
     * @param list<string> $stale
     * @param list<string> $kept
     */
    private function assertPurged(array $stale, array $kept): void
    {
        $this->tester->execute([]);

        foreach ($stale as $file) {
            $this->assertFileDoesNotExist($this->folder . '/' . $file);
        }
        foreach ($kept as $file) {
            $this->assertFileExists($this->folder . '/' . $file);
        }
    }
}
