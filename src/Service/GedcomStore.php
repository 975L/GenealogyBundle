<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Event\TreeImportedEvent;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedzipReader;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\MediaMatcher;
use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

// Keeps the last GEDCOM imported, outside the public folder: the file stays the reference, the database a copy for the pages, and a copy without addresses nor submitter the one the tree viewers read. A GEDCOM, or a GEDZIP carrying its media, dropped in the inbox (by FTP, whatever the software that wrote it) is imported from there
class GedcomStore
{
    // One import of a tree at a time, from the back office or the console
    private const string LOCK = 'c975l-genealogy-import';

    // What the inbox takes: a GEDCOM, or a GEDZIP
    private const array DROPPED = ['ged', 'zip'];

    // Seconds a dropped file is left untouched before it is taken, so that a file still arriving by FTP is never read half written
    private const int SETTLE = 120;

    public function __construct(
        private readonly GedcomImporter $gedcomImporter,
        private readonly LockFactory $lockFactory,
        private readonly TreeCacheInvalidator $treeCacheInvalidator,
        private readonly GedzipReader $gedzipReader,
        private readonly TreeHistory $treeHistory,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TreeFoldersInterface $treeFolders,
        private readonly MediaMatcher $mediaMatcher,
    ) {
    }

    // The folder a GEDCOM is dropped in to be imported
    public function getInbox(): string
    {
        return $this->treeFolders->get('inbox');
    }

    // The latest GEDCOM or GEDZIP dropped in the inbox and left untouched for a while, null when it holds none
    public function getDropped(): ?string
    {
        $dropped = null;
        foreach ($this->droppedFiles() as $file) {
            if ($file->getMTime() <= time() - self::SETTLE && (null === $dropped || $file->getMTime() > $dropped->getMTime())) {
                $dropped = $file;
            }
        }

        return $dropped?->getPathname();
    }

    // Imports the latest GEDCOM of the inbox and removes it with the older ones, outdated, a file arrived meanwhile kept for the next run; a file the import refuses is set aside as ".refused" rather than tried again at every run. Null when the inbox holds none
    public function importDropped(bool $force = false): ?ImportReport
    {
        $dropped = $this->getDropped();
        if (null === $dropped) {
            return null;
        }

        $filesystem = new Filesystem();
        $droppedAt = (int) filemtime($dropped);
        try {
            $report = $this->replace($dropped, $force);
        } catch (InvalidGedcomException $exception) {
            $filesystem->rename($dropped, $dropped . '.refused', true);

            throw $exception;
        }
        foreach ($this->droppedFiles() as $file) {
            if ($file->getPathname() === $dropped || $file->getMTime() <= $droppedAt) {
                $filesystem->remove($file->getPathname());
            }
        }

        return $report;
    }

    // The GEDCOM and GEDZIP files of the inbox, none when it is missing
    /** @return list<\SplFileInfo> */
    private function droppedFiles(): array
    {
        return MediaFiles::filesOf($this->treeFolders->get('inbox'), self::DROPPED);
    }

    // The path of the GEDCOM kept, whether it exists yet or not
    public function getPath(): string
    {
        return $this->treeFolders->get('gedcom') . '/tree.ged';
    }

    // Imports a new GEDCOM, or the one of a GEDZIP whose media are written into the media folder once the import succeeded, each media then tied to its file (MediaMatcher), from a copy of its own, then puts it in place of the one kept, the cached pages dropped once the tree or a media changed and TreeImportedEvent dispatched once the tree changed: a file the import refuses or fails on leaves the database, the file and the media as they were, and a reader never meets half a file
    public function replace(string $source, bool $force = false): ImportReport
    {
        $lock = $this->lockFactory->createLock(TreeLock::key(self::LOCK, $this->treeFolders), 3600);
        if (!$lock->acquire()) {
            throw new ImportBusyException('Another import of the tree is running.');
        }

        $filesystem = new Filesystem();
        try {
            $folder = $this->treeFolders->get('gedcom');
            $filesystem->mkdir($folder);
            $copy = $filesystem->tempnam($folder, 'tree-', '.ged');
            $zip = GedzipReader::isZip($source);
            $mark = $this->treeHistory->lastEntry();
            try {
                if ($zip) {
                    $this->gedzipReader->gedcom($source, $copy);
                } else {
                    $filesystem->copy($source, $copy, true);
                }
                $report = $this->gedcomImporter->import($copy, $force, $this->getPath());
            } catch (\Throwable $exception) {
                $filesystem->remove($copy);

                throw $exception;
            }

            $filesystem->rename($copy, $this->getPath(), true);
            $written = $zip ? $this->gedzipReader->media($source) : 0;
            // Matched even when the GEDCOM is unchanged, media sent alone after it waiting for that
            $matched = $this->mediaMatcher->match($this->getPath());
            $report = $report->withMissing($matched['missing']);
            if (!$report->unchanged || $written > 0 || $matched['relinked'] > 0) {
                $this->treeCacheInvalidator->invalidate();
            }
            // The application told once the tree is committed, with the history as it was before this import
            if (!$report->unchanged) {
                $this->eventDispatcher->dispatch(new TreeImportedEvent($report, $mark));
            }

            return $report;
        } finally {
            $lock->release();
        }
    }
}
