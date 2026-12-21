<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use Doctrine\ORM\EntityManager;
use Symfony\Component\Filesystem\Filesystem;

// Trees imported one after the other into a fresh database, each file read against the former one, their files removed after the test
trait SuccessiveImportsTrait
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    private GedcomImporter $importer;

    private string $folder;

    private ?string $former = null;

    // A fresh database and the folder the files are written to
    private function startImports(): void
    {
        $this->entityManager = TestEntityManager::create();
        $this->importer = $this->importer($this->entityManager);
        $this->folder = sys_get_temp_dir() . '/genealogy-imports-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // Imports a tree after the former one, so that the history tells what changed
    private function importAfter(string $tree, bool $force = false): void
    {
        $path = $this->folder . '/' . bin2hex(random_bytes(4)) . '.ged';
        new Filesystem()->dumpFile($path, $tree);
        $this->importer->import($path, $force, $this->former);
        $this->former = $path;
        $this->entityManager->clear();
    }
}
