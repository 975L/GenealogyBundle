<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Scheduler;

use c975L\ConfigBundle\Scheduler\MaintenanceTask;
use c975L\ConfigBundle\Scheduler\MaintenanceTaskProviderInterface;

// The commands this bundle needs run on a cadence, scheduled by the site without anything to list in its own MaintenanceSchedule
class GenealogyMaintenanceTaskProvider implements MaintenanceTaskProviderInterface
{
    public function getMaintenanceTasks(): array
    {
        return [
            // A GEDCOM dropped in the inbox imported, then the thumbnails and books of any new tree drawn, within ten minutes; an empty inbox and no new import cost a directory listing and a query
            new MaintenanceTask('*/10 * * * *', 'c975l:genealogy:prepare'),
        ];
    }
}
