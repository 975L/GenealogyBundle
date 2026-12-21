<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Media\TreeFoldersInterface;

// The folders of the tree's files a test names one by one, any other under a root that does not exist
final class TestFolders implements TreeFoldersInterface
{
    /** @param array<string, string> $folders */
    public function __construct(
        private readonly array $folders = [],
    ) {
    }

    // The folder named by the test, or one under a root that does not exist
    public function get(string $folder): string
    {
        return $this->folders[$folder] ?? sys_get_temp_dir() . '/genealogy-none/' . $folder;
    }
}
