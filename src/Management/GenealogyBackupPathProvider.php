<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Management;

use c975L\ConfigBundle\Management\BackupPath;
use c975L\ConfigBundle\Management\BackupPathProviderInterface;

// GEDCOM, media and saves in default places, not replayed by deployment, with drawn books and thumbnails kept
class GenealogyBackupPathProvider implements BackupPathProviderInterface
{
    public function getBackupPaths(): array
    {
        return [
            new BackupPath('private/medias/genealogy/gedcom', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/medias', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/exports', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/prints', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/thumbnails', BackupPath::MODE_MIRROR),
        ];
    }
}
