<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

// Where the files of the tree are kept: a site holding several trees aliases this interface to a service of its own, giving the folders of the tree being read
interface TreeFoldersInterface
{
    // The absolute path of a folder of the tree's files ("gedcom", "inbox", "medias", "exports", "prints", "thumbnails" or one of their sub-folders), whether it exists yet or not
    public function get(string $folder): string;
}
