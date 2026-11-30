<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// The media files on disk: a path read in the GEDCOM is resolved under the media folder, and nowhere else
class MediaFiles
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
    ) {
    }

    // The folder holding the media, relative to the project unless written as an absolute path
    public function getFolder(): string
    {
        $folder = trim((string) $this->configService->get('genealogy-media-folder'));
        if ('' === $folder) {
            $folder = 'var/genealogy/media';
        }

        return str_starts_with($folder, '/') ? rtrim($folder, '/') : $this->projectDir . '/' . trim($folder, '/');
    }

    // The absolute path of a media file, null when it is missing or would leave the media folder
    public function resolve(string $path): ?string
    {
        // realpath() throws on a null byte, which would answer a 500
        if (str_contains($path, "\0")) {
            return null;
        }

        $root = realpath($this->getFolder());
        $file = realpath($this->getFolder() . '/' . $path);

        // realpath() resolves the "../" a request may carry before the prefix is compared
        if (false === $root || false === $file || !is_file($file) || !str_starts_with($file, $root . '/')) {
            return null;
        }

        return $file;
    }
}
