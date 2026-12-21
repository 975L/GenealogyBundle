<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// The files of the one tree of the site, under private/medias/genealogy of the project
#[AsAlias(TreeFoldersInterface::class)]
class TreeFolders implements TreeFoldersInterface
{
    // The root relative to the project, as the settings and the backups name it
    public const string ROOT = 'private/medias/genealogy';

    public function __construct(
        #[Autowire('%kernel.project_dir%/' . self::ROOT)]
        private readonly string $root,
    ) {
    }

    // The folder under the root
    public function get(string $folder): string
    {
        return $this->root . '/' . trim($folder, '/');
    }
}
