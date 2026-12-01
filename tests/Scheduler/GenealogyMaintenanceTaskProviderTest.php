<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Scheduler;

use c975L\GenealogyBundle\Management\GenealogyBackupPathProvider;
use c975L\GenealogyBundle\Scheduler\GenealogyMaintenanceTaskProvider;
use PHPUnit\Framework\TestCase;

// The inbox imported on a cadence, and the GEDCOM kept among what a backup saves
class GenealogyMaintenanceTaskProviderTest extends TestCase
{
    public function testTheInboxIsImportedAndPreparedOnACadence(): void
    {
        $this->assertSame(['c975l:genealogy:prepare'], array_map(static fn ($task): string => $task->command, new GenealogyMaintenanceTaskProvider()->getMaintenanceTasks()));
    }

    public function testTheGedcomKeptIsBackedUp(): void
    {
        $this->assertSame(['private/medias/genealogy/gedcom', 'private/medias/genealogy/medias', 'private/medias/genealogy/sauvegardes', 'private/medias/genealogy/livres', 'private/medias/genealogy/vignettes'], array_map(static fn ($path): string => $path->path, new GenealogyBackupPathProvider()->getBackupPaths()));
    }
}
