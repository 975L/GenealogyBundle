<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\EventListener;

use c975L\GenealogyBundle\Entity\Person;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;

// On SQLite the binary collation of the xref columns is dropped: SQLite knows no utf8mb4_bin, and its own default, BINARY, already tells case apart
#[AsDoctrineListener(event: Events::loadClassMetadata)]
class SqliteCollationListener
{
    // Removes the xref collation from the columns of a class read on a SQLite connection, read from the parameters so no connection is opened
    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $driver = (string) ($args->getObjectManager()->getConnection()->getParams()['driver'] ?? '');
        if (!str_contains($driver, 'sqlite')) {
            return;
        }

        foreach ($args->getClassMetadata()->fieldMappings as $mapping) {
            if (Person::XREF_COLLATION === ($mapping->options['collation'] ?? null)) {
                unset($mapping->options['collation']);
            }
        }
    }
}
