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

// The GEDCOM kept by the last import, the media and the saves of the genealogy software in their default places, which no deployment replays, with the books and thumbnails drawn from them, kept to spare drawing them again
class GenealogyBackupPathProvider implements BackupPathProviderInterface
{
    public function getBackupPaths(): array
    {
        return [
            new BackupPath('private/medias/genealogy/gedcom', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/medias', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/sauvegardes', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/livres', BackupPath::MODE_MIRROR),
            new BackupPath('private/medias/genealogy/vignettes', BackupPath::MODE_MIRROR),
        ];
    }
}
