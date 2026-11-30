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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

#[RequiresPhpExtension('pdo_sqlite')]
class GedcomStoreTest extends TestCase
{
    private string $folder;

    private EntityManager $entityManager;

    private LockFactory $lockFactory;

    private GedcomStore $store;

    /** @var list<list<string>> */
    private array $invalidated = [];

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-' . bin2hex(random_bytes(4));
        $this->entityManager = TestEntityManager::create();
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');
        $this->lockFactory = new LockFactory(new InMemoryStore());
        $cache = $this->createStub(TagAwareCacheInterface::class);
        $cache->method('invalidateTags')->willReturnCallback(function (array $tags): bool {
            $this->invalidated[] = $tags;

            return true;
        });
        $this->store = new GedcomStore(new GedcomImporter(new GedcomParser(), new RecordMapper(), $this->entityManager, $configService, TestTwig::translator()), $this->lockFactory, new TreeCacheInvalidator($cache), $this->folder);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    private function fixture(): string
    {
        return \dirname(__DIR__) . '/Fixtures/tree.ged';
    }

    // The file imported is kept, its copy aside gone, the viewers' copy written beside it
    public function testTheFileIsKeptOnceImported(): void
    {
        $this->assertFileDoesNotExist($this->store->getPublicPath());

        $this->store->replace($this->fixture());

        $this->assertFileEquals($this->fixture(), $this->store->getPath());
        $this->assertSame(['tree-public.ged', 'tree.ged'], array_values(array_diff(scandir($this->folder) ?: [], ['.', '..'])));
        $this->assertStringContainsString('0 @I0001@ INDI', (string) file_get_contents($this->store->getPublicPath()));

        // The cached pages of the tree are dropped once, the same file again dropping nothing
        $this->store->replace($this->fixture());
        $this->assertSame([[TreeCacheInvalidator::CACHE_TAG]], $this->invalidated);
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
        $this->assertSame(['tree-public.ged', 'tree.ged'], array_values(array_diff(scandir($this->folder) ?: [], ['.', '..'])));
        $this->assertCount(4, $this->entityManager->getRepository(Person::class)->findAll());
    }

    // A second import waits for nobody: it is refused while the first holds the lock
    public function testASecondImportIsRefusedWhileOneRuns(): void
    {
        $lock = $this->lockFactory->createLock('c975l-genealogy-import');
        $lock->acquire();

        $this->expectException(ImportBusyException::class);
        try {
            $this->store->replace($this->fixture());
        } finally {
            $lock->release();
        }
    }
}
