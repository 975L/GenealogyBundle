<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Media\TreeFoldersInterface;

// The key of a lock of the tree, its GEDCOM folder in it, so that a site holding several trees imports or prepares one while another does
final class TreeLock
{
    // The lock's name followed by a hash of the folder of the tree being read
    public static function key(string $name, TreeFoldersInterface $treeFolders): string
    {
        return $name . '-' . hash('xxh128', $treeFolders->get('gedcom'));
    }
}
