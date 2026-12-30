<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Event\TreeImportedEvent;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\GedzipReader;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\MediaMatcher;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Service\TreeLock;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use c975L\GenealogyBundle\Tests\Fixtures\TestImporter;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[RequiresPhpExtension('pdo_sqlite')]
class GedcomStoreTest extends TestCase
{
    private string $folder;

    private EntityManager $entityManager;

    private LockFactory $lockFactory;

    private GedcomStore $store;

    private TagAwareCacheInterface $cache;

    /** @var list<list<string>> */
    private array $invalidated = [];

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-' . bin2hex(random_bytes(4));
        $this->entityManager = TestEntityManager::create();
        $this->lockFactory = new LockFactory(new InMemoryStore());
        $cache = $this->createStub(TagAwareCacheInterface::class);
        $cache->method('invalidateTags')->willReturnCallback(function (array $tags): bool {
            $this->invalidated[] = $tags;

            return true;
        });
        $this->cache = $cache;
        $this->store = $this->store($this->createStub(EventDispatcherInterface::class));
    }

    private function store(EventDispatcherInterface $eventDispatcher): GedcomStore
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');

        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->folder . '/media']), '/');

        return new GedcomStore(TestImporter::create($this->entityManager, $configService), $this->lockFactory, new TreeCacheInvalidator($this->cache), new GedzipReader($mediaFiles, new TestConfig(['genealogy-media-root' => 'Medias'])), new TreeHistory($this->entityManager, $this->cache), $eventDispatcher, new TestFolders(['gedcom' => $this->folder, 'inbox' => $this->folder . '-inbox']), new MediaMatcher(new GedcomParser(), $this->entityManager, $mediaFiles));
    }

    // Media sent after their GEDCOM, unchanged, in folders of their own are tied to their file, the pages dropped and those still missing told
    #[RequiresPhpExtension('zip')]
    public function testMediaSentInOtherFoldersAreTied(): void
    {
        $this->assertSame(['Records/Sample-Birth-Copy.jpg', 'Records/Sample-Birth.jpg'], $this->store->replace($this->fixture())->missing);
        $this->invalidated = [];
        $this->gedzip(['gedcom.ged' => (string) file_get_contents($this->fixture()), 'Export/Scans/Sample-Birth.jpg' => 'picture']);

        $report = $this->store->replace($this->folder . '-inbox/item-1.zip');

        $this->assertTrue($report->unchanged);
        $this->assertSame(['Records/Sample-Birth-Copy.jpg'], $report->missing);
        $this->assertSame('Export/Scans/Sample-Birth.jpg', $this->entityManager->getRepository(Media::class)->findOneBy(['xref' => 'O0001'])?->getPath());
        $this->assertSame([[TreeCacheInvalidator::CACHE_TAG]], $this->invalidated);
    }

    // The application told of an import changing the tree, with the history as it was before it, an unchanged file telling nothing
    public function testAChangedTreeIsDispatched(): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())->method('dispatch')->with($this->callback(static fn (TreeImportedEvent $event): bool => 0 === $event->mark && !$event->report->unchanged))->willReturnArgument(0);
        $store = $this->store($eventDispatcher);

        $store->replace($this->fixture());
        $store->replace($this->fixture());
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove([$this->folder, $this->folder . '-inbox']);
    }

    // A GEDZIP dropped in the inbox a while ago, holding the entries given
    /** @param array<string, string> $entries */
    private function gedzip(array $entries): void
    {
        new Filesystem()->mkdir($this->folder . '-inbox');
        $zip = new \ZipArchive();
        $zip->open($this->folder . '-inbox/item-1.zip', \ZipArchive::CREATE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        touch($this->folder . '-inbox/item-1.zip', time() - 300);
    }

    private function fixture(): string
    {
        return \dirname(__DIR__) . '/Fixtures/tree.ged';
    }

    // The file imported is kept, its copy aside gone
    public function testTheFileIsKeptOnceImported(): void
    {
        $this->store->replace($this->fixture());

        $this->assertFileEquals($this->fixture(), $this->store->getPath());
        $this->assertSame(['tree.ged'], array_values(array_diff(scandir($this->folder) ?: [], ['.', '..'])));

        // The cached pages of the tree are dropped once, the same file again dropping nothing
        $this->store->replace($this->fixture());
        $this->assertSame([[TreeCacheInvalidator::CACHE_TAG]], $this->invalidated);
    }

    // The next file is compared to the one kept, its changes joining the history
    public function testTheNextFileIsComparedToTheOneKept(): void
    {
        $this->store->replace($this->fixture());
        $next = $this->folder . '-next.ged';
        file_put_contents($next, str_replace('2 DATE 2 OCT 1944', '2 DATE 3 OCT 1944', (string) file_get_contents($this->fixture())));

        try {
            $this->store->replace($next);
        } finally {
            new Filesystem()->remove($next);
        }
        $changes = $this->entityManager->getRepository(HistoryEntry::class)->findBy(['action' => HistoryAction::Changed]);
        $this->assertCount(1, $changes);
        $this->assertSame(['I0004', '2 OCT 1944', '3 OCT 1944'], [TestEntityManager::xrefOf($this->entityManager, $changes[0]->getUid()), $changes[0]->getOldValue()[1] ?? null, $changes[0]->getNewValue()[1] ?? null]);
    }

    // A refused file leaves the file kept and the database as they were
    public function testARefusedFileChangesNothing(): void
    {
        $this->store->replace($this->fixture());
        $empty = (string) tempnam(sys_get_temp_dir(), 'ged');
        file_put_contents($empty, "0 HEAD\n0 TRLR\n");

        try {
            $this->store->replace($empty);
            $this->fail('An empty tree was taken.');
        } catch (InvalidGedcomException) {
        } finally {
            unlink($empty);
        }

        $this->assertFileEquals($this->fixture(), $this->store->getPath());
        $this->assertSame(['tree.ged'], array_values(array_diff(scandir($this->folder) ?: [], ['.', '..'])));
        $this->assertCount(4, $this->entityManager->getRepository(Person::class)->findAll());
    }

    // A second import waits for nobody: it is refused while the first holds the lock
    public function testASecondImportIsRefusedWhileOneRuns(): void
    {
        $lock = $this->lockFactory->createLock(TreeLock::key('c975l-genealogy-import', new TestFolders(['gedcom' => $this->folder])));
        $lock->acquire();

        $this->expectException(ImportBusyException::class);
        try {
            $this->store->replace($this->fixture());
        } finally {
            $lock->release();
        }
    }

    // The import of another tree holds its own lock and never stops this one
    public function testAnImportOfAnotherTreeDoesNotStopThisOne(): void
    {
        $lock = $this->lockFactory->createLock(TreeLock::key('c975l-genealogy-import', new TestFolders(['gedcom' => $this->folder . '-other'])));
        $lock->acquire();

        try {
            $this->store->replace($this->fixture());
        } finally {
            $lock->release();
        }

        $this->assertFileExists($this->folder . '/tree.ged');
    }

    // The latest GEDCOM dropped in the inbox is imported and the inbox emptied of them, an empty inbox doing nothing
    public function testAGedcomDroppedInTheInboxIsImported(): void
    {
        $this->assertNull($this->store->importDropped());
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->folder . '-inbox/old.ged', 'outdated');
        touch($this->folder . '-inbox/old.ged', time() - 600);
        $filesystem->copy($this->fixture(), $this->folder . '-inbox/item-1.GED');
        touch($this->folder . '-inbox/item-1.GED', time() - 300);
        $filesystem->dumpFile($this->folder . '-inbox/notes.txt', 'kept');

        $this->assertSame($this->folder . '-inbox/item-1.GED', $this->store->getDropped());
        $report = $this->store->importDropped();
        $this->assertSame(4, $report?->counts['people']);
        $this->assertFileExists($this->store->getPath());
        $this->assertSame(['notes.txt'], array_values(array_diff(scandir($this->folder . '-inbox') ?: [], ['.', '..'])));
    }

    // A file still arriving is left alone, and one arrived during the import kept for the next run
    public function testAFileStillArrivingIsLeftAlone(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->folder . '-inbox/item-2.ged', 'half written');
        $this->assertNull($this->store->getDropped());

        $filesystem->copy($this->fixture(), $this->folder . '-inbox/item-1.ged');
        touch($this->folder . '-inbox/item-1.ged', time() - 300);
        $this->store->importDropped();

        $this->assertSame(['item-2.ged'], array_values(array_diff(scandir($this->folder . '-inbox') ?: [], ['.', '..'])));
    }

    // A file the import refuses is set aside rather than tried again at every run
    public function testARefusedGedcomIsSetAside(): void
    {
        new Filesystem()->dumpFile($this->folder . '-inbox/item-1.ged', "0 HEAD\n0 TRLR\n");
        touch($this->folder . '-inbox/item-1.ged', time() - 300);

        try {
            $this->store->importDropped();
            $this->fail('The file holding nobody was imported');
        } catch (InvalidGedcomException) {
            $this->assertFileExists($this->folder . '-inbox/item-1.ged.refused');
            $this->assertNull($this->store->getDropped());
        }
    }

    // A GEDZIP brings its media into the media folder where the import looks for them, nothing but media written, nothing outside that folder
    #[RequiresPhpExtension('zip')]
    public function testAGedzipBringsItsMedia(): void
    {
        $this->gedzip(['gedcom.ged' => (string) file_get_contents($this->fixture()), 'Records/Sample-Birth.jpg' => 'picture', '../escaped.jpg' => 'escaped', 'Records/script.php' => '<?php']);

        $report = $this->store->importDropped();

        $this->assertSame(4, $report?->counts['people']);
        $this->assertSame('picture', file_get_contents($this->folder . '/media/Records/Sample-Birth.jpg'));
        $this->assertFileExists($this->folder . '/media/escaped.jpg');
        $this->assertFileDoesNotExist($this->folder . '/media/Records/script.php');
        $this->assertFileDoesNotExist($this->folder . '/escaped.jpg');
        $this->assertSame([], array_values(array_diff(scandir($this->folder . '-inbox') ?: [], ['.', '..'])));
    }

    #[RequiresPhpExtension('zip')]
    public function testAZipWithoutGedcomIsRefused(): void
    {
        $this->gedzip(['Records/item-1.jpg' => 'picture']);

        $this->expectException(InvalidGedcomException::class);
        $this->store->importDropped();
    }

    // A GEDZIP whose GEDCOM unpacks over the limit is refused on the size it declares, before any of it is written
    #[RequiresPhpExtension('zip')]
    public function testAGedzipHoldingATooLargeGedcomIsRefused(): void
    {
        $large = $this->folder . '-inbox/large.ged';
        new Filesystem()->dumpFile($large, '');
        $handle = fopen($large, 'r+');
        self::assertIsResource($handle);
        ftruncate($handle, GedcomParser::MAX_BYTES + 1);
        fclose($handle);
        $zip = new \ZipArchive();
        $zip->open($this->folder . '-inbox/item-1.zip', \ZipArchive::CREATE);
        $zip->addFile($large, 'gedcom.ged');
        $zip->close();

        $this->expectException(InvalidGedcomException::class);
        $this->expectExceptionMessage('GEDZIP is too large');

        $this->store->replace($this->folder . '-inbox/item-1.zip');
    }

    // A GEDZIP the import refuses writes none of its media
    #[RequiresPhpExtension('zip')]
    public function testARefusedGedzipWritesNoMedia(): void
    {
        $this->gedzip(['gedcom.ged' => "0 HEAD\n0 TRLR\n", 'Records/item-1.jpg' => 'picture']);

        try {
            $this->store->replace($this->folder . '-inbox/item-1.zip');
            $this->fail('A tree holding nobody was taken.');
        } catch (InvalidGedcomException) {
        }

        $this->assertFileDoesNotExist($this->folder . '/media/Records/item-1.jpg');
    }

    // An entry unpacking to more than it declares, as a zip bomb does, is not written, nor left half written
    #[RequiresPhpExtension('zip')]
    public function testAMediaLargerThanItDeclaresIsNotWritten(): void
    {
        $this->gedzip(['gedcom.ged' => (string) file_get_contents($this->fixture()), 'Records/item-1.jpg' => str_repeat('x', 1024 ** 2)]);
        $zipPath = $this->folder . '-inbox/item-1.zip';
        $zip = (string) file_get_contents($zipPath);
        $declared = pack('V', 1000);
        // The size declared in the local header, 30 bytes before the name, then in the central one, 46 bytes before it
        $zip = substr_replace($zip, $declared, (int) strpos($zip, 'Records/item-1.jpg') - 30 + 22, 4);
        $zip = substr_replace($zip, $declared, (int) strrpos($zip, 'Records/item-1.jpg') - 46 + 24, 4);
        file_put_contents($zipPath, $zip);

        $this->store->replace($zipPath);

        $this->assertFileDoesNotExist($this->folder . '/media/Records/item-1.jpg');
        $this->assertSame([], glob($this->folder . '/media/Records/*.tmp'));
    }

    // A media changed at the same size is written again, one unchanged left as it is
    #[RequiresPhpExtension('zip')]
    public function testAMediaChangedAtTheSameSizeIsWrittenAgain(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->folder . '/media/Records/item-1.jpg', 'picture-a');
        $filesystem->dumpFile($this->folder . '/media/Records/item-2.jpg', 'picture-c');
        touch($this->folder . '/media/Records/item-2.jpg', 1000);
        $this->gedzip(['gedcom.ged' => (string) file_get_contents($this->fixture()), 'Records/item-1.jpg' => 'picture-b', 'Records/item-2.jpg' => 'picture-c']);

        $this->store->replace($this->folder . '-inbox/item-1.zip');

        $this->assertSame('picture-b', file_get_contents($this->folder . '/media/Records/item-1.jpg'));

        // The same tree again with a media changed drops the cached pages, its thumbnails and books showing it
        $this->invalidated = [];
        $this->gedzip(['gedcom.ged' => (string) file_get_contents($this->fixture()), 'Records/item-1.jpg' => 'picture-d']);
        $this->store->replace($this->folder . '-inbox/item-1.zip');
        $this->assertSame([[TreeCacheInvalidator::CACHE_TAG]], $this->invalidated);
        $this->assertSame(1000, filemtime($this->folder . '/media/Records/item-2.jpg'));
    }
}
