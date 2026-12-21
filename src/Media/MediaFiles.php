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

// The media files on disk: a path read in the GEDCOM is resolved under the media folder, a save under the exports folder, and nowhere else
class MediaFiles
{
    // What the exports folder hands out: the saves and exports of a genealogy software and their reports, never another file left there (a database copy, a script)
    public const array EXPORT_EXTENSIONS = ['csv', 'ged', 'gpkg', 'gramps', 'ics', 'pdf', 'vcs', 'zip'];

    private readonly TreeFoldersInterface $treeFolders;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        ?TreeFoldersInterface $treeFolders = null,
    ) {
        $this->treeFolders = $treeFolders ?? new TreeFolders($projectDir . '/' . TreeFolders::ROOT);
    }

    // The folder holding the media, relative to the project unless written as an absolute path
    public function getFolder(): string
    {
        return $this->setting('genealogy-media-folder', 'medias');
    }

    // The folder holding the saves and exports of the genealogy software offered to the members, whatever it put there
    public function getExportsFolder(): string
    {
        return $this->setting('genealogy-exports-folder', 'exports');
    }

    // The absolute path of a media file, null when it is missing or would leave the media folder; a path in sub-folders falls back on its file name, for a media folder kept flat, and one without the ids its file now ends with falls back on that file, so that an address or a block written before still opens it
    public function resolve(string $path): ?string
    {
        $folder = $this->getFolder();

        return self::resolveIn($folder, $path) ?? (str_contains($path, '/') ? self::resolveIn($folder, basename($path)) : null) ?? self::identified($folder, $path);
    }

    // Whether a file bears the name asked for followed by the ids of its people, "Item-Record-I1-I2.jpg" for "Item-Record.jpg"
    public static function isIdentified(string $file, string $name): bool
    {
        return 1 === preg_match('/^' . preg_quote(pathinfo($name, PATHINFO_FILENAME), '/') . '(?:-[A-Z]\d+)+\.' . preg_quote(pathinfo($name, PATHINFO_EXTENSION), '/') . '$/', $file);
    }

    // The absolute path of the one file bearing that name with ids, null for none or several
    private static function identified(string $folder, string $path): ?string
    {
        $directory = \dirname($path);
        if (str_contains($path, "\0") || !is_dir($folder . '/' . $directory)) {
            return null;
        }
        $files = array_values(array_filter(self::entries($folder . '/' . $directory), static fn (\SplFileInfo $file): bool => self::isIdentified($file->getFilename(), basename($path))));

        return 1 === \count($files) ? self::resolveIn($folder, $directory . '/' . $files[0]->getFilename()) : null;
    }

    // The saves and exports offered to the members, in name order
    /** @return list<\SplFileInfo> */
    public function exports(): array
    {
        return self::filesOf($this->getExportsFolder(), self::EXPORT_EXTENSIONS);
    }

    // The absolute path of a save given by its name, null when it is not one the exports folder offers
    public function resolveExport(string $name): ?string
    {
        $folder = $this->getExportsFolder();
        if (str_contains($name, '/') || !\in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXPORT_EXTENSIONS, true)) {
            return null;
        }

        return self::resolveIn($folder, $name);
    }

    // The absolute path of a file under the given folder, null when it is missing or would leave that folder
    public static function resolveIn(string $folder, string $path): ?string
    {
        // realpath() throws on a null byte, which would answer a 500
        if (str_contains($path, "\0")) {
            return null;
        }

        $root = realpath($folder);
        $file = realpath($folder . '/' . $path);

        // realpath() resolves the "../" a request may carry before the prefix is compared
        if (false === $root || false === $file || !is_file($file) || !str_starts_with($file, $root . '/')) {
            return null;
        }

        return $file;
    }

    // The files right in a folder with one of the extensions given, in name order, none when the folder is missing
    /**
     * @param list<string> $extensions
     *
     * @return list<\SplFileInfo>
     */
    public static function filesOf(string $folder, array $extensions): array
    {
        $files = [];
        foreach (self::entries($folder) as $entry) {
            if ($entry->isFile() && \in_array(strtolower($entry->getExtension()), $extensions, true)) {
                $files[] = $entry;
            }
        }
        usort($files, static fn (\SplFileInfo $a, \SplFileInfo $b): int => strcmp($a->getFilename(), $b->getFilename()));

        return $files;
    }

    // The versions of a drawing in a folder, each named "<prefix>-<fingerprint of 16 hex>.<extension>": compared as text, a "*" or a "[" of the prefix never taken for a pattern
    /** @return list<string> */
    public static function versions(string $folder, string $prefix, string $extension): array
    {
        $pattern = '/^' . preg_quote($prefix, '/') . '-[0-9a-f]{16}\\.' . preg_quote($extension, '/') . '$/';
        $versions = [];
        foreach (self::entries($folder) as $entry) {
            if ($entry->isFile() && 1 === preg_match($pattern, $entry->getFilename())) {
                $versions[] = $entry->getPathname();
            }
        }

        return $versions;
    }

    // Whether a file is named as the version of a drawing, "<prefix>-<fingerprint of 16 hex>.<extension>"
    public static function isVersion(string $name): bool
    {
        return 1 === preg_match('/-[0-9a-f]{16}\.[a-z]+$/', $name);
    }

    // What a folder holds, nothing when it is missing; read without glob(), which takes a "[" of a name for a pattern
    /** @return list<\SplFileInfo> */
    public static function entries(string $folder): array
    {
        return is_dir($folder) ? iterator_to_array(new \FilesystemIterator($folder, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO), false) : [];
    }

    // The folder a setting names, relative to the project unless written from the root; the one of the tree's files while it is left empty or at its default
    private function setting(string $slug, string $default): string
    {
        $folder = trim((string) $this->configService->get($slug));
        if ('' === $folder || TreeFolders::ROOT . '/' . $default === trim($folder, '/')) {
            return $this->treeFolders->get($default);
        }

        return str_starts_with($folder, '/') ? rtrim($folder, '/') : $this->projectDir . '/' . trim($folder, '/');
    }
}
