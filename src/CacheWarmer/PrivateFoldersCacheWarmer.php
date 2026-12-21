<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\CacheWarmer;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\TreeFolders;
use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

// Brings the private folders named in French before v1.16.0 to their English names, and the drawings kept side by side before v1.20.0 to the sub-folder of their kind, as soon as the container is built after the update, so that nothing is drawn again nor missing from a page; costs three is_dir() and the reading of two folders afterwards
class PrivateFoldersCacheWarmer implements CacheWarmerInterface
{
    // The drawings, the previews first so that their folder is gone from the thumbnails' when those are moved
    private const array DRAWINGS = ['vignettes/apercus' => 'thumbnails', 'vignettes' => 'thumbnails', 'livres' => 'prints'];

    private const string FORMER_EXPORTS = 'sauvegardes';

    private const string EXPORTS = 'exports';

    public function __construct(
        private readonly Connection $connection,
        private readonly ConfigServiceInterface $configService,
        private readonly MediaFiles $mediaFiles,
        private readonly TreeFoldersInterface $treeFolders,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    // Run whenever the container is built, not only by cache:warmup: no page may be served before the folders are in place
    public function isOptional(): bool
    {
        return false;
    }

    // The former folders only exist on a site keeping its single tree in the bundle's folders, a site giving folders of its own having none to bring
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        if (!$this->treeFolders instanceof TreeFolders) {
            return [];
        }

        foreach (self::DRAWINGS as $former => $folder) {
            $this->move($former, $folder);
        }
        foreach (['prints', 'thumbnails'] as $folder) {
            $this->sort($this->path($folder));
        }
        $this->moveExports();

        return [];
    }

    // The exports folder moved with the setting naming it, both left as they are when the database cannot be read or when the site named a folder of its own
    private function moveExports(): void
    {
        if (!is_dir($this->path(self::FORMER_EXPORTS))) {
            return;
        }

        try {
            $this->connection->executeStatement('UPDATE site_config SET value = ? WHERE slug = ? AND value = ?', [TreeFolders::ROOT . '/' . self::EXPORTS, 'genealogy-exports-folder', TreeFolders::ROOT . '/' . self::FORMER_EXPORTS]);
        } catch (DbalException $exception) {
            $this->logger?->warning('Genealogy exports folder not renamed, the database could not be read', ['reason' => $exception->getMessage()]);

            return;
        }

        $this->configService->invalidateCache();
        if ($this->mediaFiles->getExportsFolder() === $this->path(self::EXPORTS)) {
            $this->move(self::FORMER_EXPORTS, self::EXPORTS);
        }
    }

    // The drawings kept right in a folder moved to the sub-folder of their kind, their fingerprint kept so that none is drawn again; one already there is left where it was
    private function sort(string $folder): void
    {
        foreach (MediaFiles::entries($folder) as $entry) {
            $target = $entry->isFile() ? DrawingFolders::target($entry->getFilename()) : null;
            if (null === $target) {
                continue;
            }
            $moved = $folder . '/' . $target;
            $directory = \dirname($moved);
            if (!file_exists($moved) && (is_dir($directory) || @mkdir($directory) || is_dir($directory)) && !@rename($entry->getPathname(), $moved)) {
                $this->logger?->warning('Genealogy drawing not moved to the folder of its kind', ['from' => $entry->getPathname(), 'to' => $moved]);
            }
        }
    }

    // A folder renamed at once, or file by file into one already there; a file of the same name is left where it was, nothing being overwritten nor deleted
    private function move(string $former, string $folder): void
    {
        $source = $this->path($former);
        $target = $this->path($folder);
        if (!is_dir($source) || (!file_exists($target) && @rename($source, $target))) {
            return;
        }

        foreach (MediaFiles::entries($source) as $entry) {
            $moved = $target . '/' . $entry->getFilename();
            if (!file_exists($moved)) {
                @rename($entry->getPathname(), $moved);
            }
        }

        // Refused by the system while something is left in it
        if (!@rmdir($source) && is_dir($source)) {
            $this->logger?->warning('Genealogy folder not emptied into its new name', ['from' => $source, 'to' => $target]);
        }
    }

    // A folder of the tree's files
    private function path(string $folder): string
    {
        return $this->treeFolders->get($folder);
    }
}
