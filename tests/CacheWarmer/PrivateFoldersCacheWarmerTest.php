<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\CacheWarmer;

use c975L\GenealogyBundle\CacheWarmer\PrivateFoldersCacheWarmer;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\TreeFolders;
use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// The folders named in French moved once to their English names, nothing lost nor overwritten on the way
class PrivateFoldersCacheWarmerTest extends TestCase
{
    private const string ROOT = 'private/medias/genealogy/';

    private string $project;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-folders-' . bin2hex(random_bytes(4));
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testTheFormerFoldersAreMovedWithTheirFiles(): void
    {
        $this->setting(self::ROOT . 'sauvegardes');
        foreach (['livres/I1.pdf', 'vignettes/item-1.webp', 'vignettes/apercus/roue-I1.webp', 'sauvegardes/tree.ged'] as $file) {
            $this->write($file, 'former');
        }

        // Run twice: the second one finds nothing left to do
        $this->warmUp(self::ROOT . 'exports');
        $this->warmUp(self::ROOT . 'exports');

        foreach (['prints/I1.pdf', 'thumbnails/item-1.webp', 'thumbnails/roue-I1.webp', 'exports/tree.ged'] as $file) {
            $this->assertStringEqualsFile($this->path($file), 'former');
        }
        foreach (['livres', 'vignettes', 'sauvegardes'] as $folder) {
            $this->assertDirectoryDoesNotExist($this->path($folder));
        }
        $this->assertSame(self::ROOT . 'exports', $this->connection->fetchOne('SELECT value FROM site_config'));
    }

    // A site giving folders of its own, as one holding a tree per family, has no former folder and no tree to ask them of while the container is built
    public function testASiteGivingFoldersOfItsOwnIsLeftAlone(): void
    {
        $treeFolders = $this->createStub(TreeFoldersInterface::class);
        $treeFolders->method('get')->willThrowException(new \LogicException('No tree is being read.'));
        $config = new TestConfig([]);

        $this->assertSame([], new PrivateFoldersCacheWarmer($this->connection, $config, new MediaFiles($config, $this->project), $treeFolders)->warmUp(''));
    }

    // A folder already there under its new name takes the missing files and keeps its own
    public function testAFileAlreadyThereIsNeverOverwritten(): void
    {
        $this->write('livres/I1.pdf', 'former');
        $this->write('livres/I2.pdf', 'former');
        $this->write('prints/I1.pdf', 'current');

        $this->warmUp('');

        $this->assertStringEqualsFile($this->path('prints/I1.pdf'), 'current');
        $this->assertStringEqualsFile($this->path('prints/I2.pdf'), 'former');
        $this->assertStringEqualsFile($this->path('livres/I1.pdf'), 'former');
    }

    // The drawings kept side by side moved to the sub-folder of their kind, their name without it, the A4 sheets apart from the poster, a book by its id alone; a thumbnail of a media, a retired kind and a file already there left alone
    public function testTheDrawingsAreSortedByKind(): void
    {
        $hex = '-0123456789abcdef';
        $moved = [
            'prints/roue-I1-fr' . $hex . '.pdf' => 'prints/wheel/I1-fr' . $hex . '.pdf',
            'prints/roue-a4-I1-fr' . $hex . '.pdf' => 'prints/wheel-a4/I1-fr' . $hex . '.pdf',
            'prints/implexe-F1-fr' . $hex . '.pdf' => 'prints/implex/F1-fr' . $hex . '.pdf',
            'prints/implexes-I1-fr' . $hex . '.pdf' => 'prints/implexes/I1-fr' . $hex . '.pdf',
            'livres/I1' . $hex . '.pdf' => 'prints/book/I1' . $hex . '.pdf',
            'prints/I2.step' => 'prints/book/I2.step',
        ];
        $left = ['prints/fiche-I1-fr' . $hex . '.pdf', 'thumbnails/livre-I1' . $hex . '.webp', 'thumbnails/' . str_repeat('a', 32) . '.webp', 'prints/garde-I1-fr' . $hex . '.pdf'];
        foreach ([...array_keys($moved), ...$left] as $file) {
            $this->write($file, 'former');
        }
        $this->write('prints/cover-sheet/I1-fr' . $hex . '.pdf', 'current');

        // Run twice: the second one finds nothing left to do
        $this->warmUp('');
        $this->warmUp('');

        foreach ($moved as $former => $file) {
            $this->assertFileDoesNotExist($this->path($former));
            $this->assertStringEqualsFile($this->path($file), 'former');
        }
        foreach ($left as $file) {
            $this->assertStringEqualsFile($this->path($file), 'former');
        }
        $this->assertStringEqualsFile($this->path('prints/cover-sheet/I1-fr' . $hex . '.pdf'), 'current');
    }

    // A site naming a folder of its own keeps its setting, and whatever it left in the former default
    public function testAFolderNamedByTheSiteIsLeftAlone(): void
    {
        $this->setting('private/item-1');
        $this->write('sauvegardes/tree.ged', 'former');

        $this->warmUp('private/item-1');

        $this->assertFileExists($this->path('sauvegardes/tree.ged'));
        $this->assertSame('private/item-1', $this->connection->fetchOne('SELECT value FROM site_config'));
    }

    // Without a readable database the exports stay where the setting still leads
    public function testTheExportsStayWhenTheSettingCannotBeRead(): void
    {
        $this->write('sauvegardes/tree.ged', 'former');

        $this->warmUp('');

        $this->assertFileExists($this->path('sauvegardes/tree.ged'));
    }

    // The setting as stored, in the table ConfigBundle keeps it in
    private function setting(string $value): void
    {
        $this->connection->executeStatement('CREATE TABLE site_config (slug VARCHAR(100), value TEXT)');
        $this->connection->insert('site_config', ['slug' => 'genealogy-exports-folder', 'value' => $value]);
    }

    private function warmUp(string $exportsFolder): void
    {
        $config = new TestConfig(['genealogy-exports-folder' => $exportsFolder]);
        new PrivateFoldersCacheWarmer($this->connection, $config, new MediaFiles($config, $this->project), new TreeFolders($this->project . '/' . TreeFolders::ROOT))->warmUp('');
    }

    private function write(string $file, string $content): void
    {
        new Filesystem()->dumpFile($this->path($file), $content);
    }

    private function path(string $file): string
    {
        return $this->project . '/' . self::ROOT . $file;
    }
}
