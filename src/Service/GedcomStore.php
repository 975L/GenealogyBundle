<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomRedactor;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;

// Keeps the last GEDCOM imported, outside the public folder: the file stays the reference, the database a copy for the pages, and a copy without addresses nor submitter the one the tree viewers read
class GedcomStore
{
    // One import at a time, from the back office or the console
    private const string LOCK = 'c975l-genealogy-import';

    public function __construct(
        private readonly GedcomImporter $gedcomImporter,
        private readonly LockFactory $lockFactory,
        private readonly TreeCacheInvalidator $treeCacheInvalidator,
        #[Autowire('%kernel.project_dir%/var/genealogy')]
        private readonly string $folder,
    ) {
    }

    // The path of the GEDCOM kept, whether it exists yet or not
    public function getPath(): string
    {
        return $this->folder . '/tree.ged';
    }

    // The path of the copy handed to the tree viewers, without submitter nor contact details
    public function getPublicPath(): string
    {
        return $this->folder . '/tree-public.ged';
    }

    // Imports a new GEDCOM from a copy of its own, then puts it in place of the one kept: a file the import refuses or fails on leaves both the database and the file as they were, and a reader never meets half a file
    public function replace(string $source, bool $force = false): ImportReport
    {
        $lock = $this->lockFactory->createLock(self::LOCK, 3600);
        if (!$lock->acquire()) {
            throw new ImportBusyException('Another import of the tree is running.');
        }

        $filesystem = new Filesystem();
        try {
            $filesystem->mkdir($this->folder);
            $copy = $filesystem->tempnam($this->folder, 'tree-', '.ged');
            $filesystem->copy($source, $copy, true);
            try {
                $report = $this->gedcomImporter->import($copy, $force);
            } catch (\Throwable $exception) {
                $filesystem->remove($copy);

                throw $exception;
            }

            $filesystem->rename($copy, $this->getPath(), true);
            $filesystem->dumpFile($this->getPublicPath(), GedcomRedactor::redact((string) file_get_contents($this->getPath())));
            if (!$report->unchanged) {
                $this->treeCacheInvalidator->invalidate();
            }

            return $report;
        } finally {
            $lock->release();
        }
    }
}
