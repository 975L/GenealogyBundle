<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\GedzipReader;
use Doctrine\ORM\EntityManagerInterface;

// Ties each media of the tree to its file whatever the folders it was sent in: the paths of a GEDCOM are those of the computer it was exported on, which the media folder seldom repeats. The file is found by its name, the folders both paths share telling two files of one name apart; a doubt leaves the media without a file rather than showing the picture of someone else
class MediaMatcher
{
    public function __construct(
        private readonly GedcomParser $gedcomParser,
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaFiles $mediaFiles,
    ) {
    }

    // Writes on each media the path its file really has, from the GEDCOM kept, telling how many changed and the paths of those left without a file
    /** @return array{relinked: int, missing: list<string>} */
    public function match(string $gedcomPath): array
    {
        $byPath = [];
        foreach ($this->entityManager->getRepository(Media::class)->findAll() as $media) {
            if ('' !== $media->getPath()) {
                $byPath[$media->getPath()][] = $media;
            }
        }

        // A path several media share may hide files of one name in several folders, an absolute path being kept as its file name alone
        $folder = $this->mediaFiles->getFolder();
        $doubtful = array_filter($byPath, static fn (array $sharing, string $path): bool => \count($sharing) > 1 || null === MediaFiles::resolveIn($folder, $path), \ARRAY_FILTER_USE_BOTH);
        if ([] === $doubtful) {
            return ['relinked' => 0, 'missing' => []];
        }

        $written = $this->writtenPaths($gedcomPath);
        $taken = array_diff_key($byPath, $doubtful);
        $lost = [];
        foreach ($doubtful as $path => $sharing) {
            if (null !== MediaFiles::resolveIn($folder, $path) && 1 === \count(array_unique(array_map(static fn (Media $media): string => $written[$media->getXref()] ?? $path, $sharing)))) {
                $taken[$path] = $sharing;
            } else {
                $lost = [...$lost, ...$sharing];
            }
        }

        $relinked = $this->relink($lost, $written, $this->files($folder, $taken));
        if ($relinked > 0) {
            $this->entityManager->flush();
        }

        return ['relinked' => $relinked, 'missing' => $this->missing($lost, $written)];
    }

    // Gives each media the file closest to the path written for it, a file two different paths claim as closely given to neither, an address on the web giving way to any other
    /**
     * @param list<Media>                 $lost
     * @param array<string, string>       $written
     * @param array<string, list<string>> $files
     */
    private function relink(array $lost, array $written, array $files): int
    {
        $claims = [];
        foreach ($lost as $media) {
            $segments = self::segments($written[$media->getXref()] ?? $media->getPath());
            [$file, $shared] = self::closest($segments, $files[end($segments)] ?? []);
            if (null !== $file) {
                $claims[$file][self::isWeb($media, $written) ? 0 : $shared][implode('/', $segments)][] = $media;
            }
        }

        $relinked = 0;
        foreach ($claims as $file => $byShared) {
            $closest = $byShared[max(array_keys($byShared))];
            foreach (1 === \count($closest) ? reset($closest) : [] as $media) {
                if ((string) $file !== $media->getPath()) {
                    $media->setPath((string) $file);
                    ++$relinked;
                }
            }
        }

        return $relinked;
    }

    // The file sharing the most of its last folders with the path, then the one in the fewest other folders, with the number of parts shared; no file when two are as close
    /**
     * @param list<string> $segments
     * @param list<string> $files
     *
     * @return array{?string, int}
     */
    private static function closest(array $segments, array $files): array
    {
        $ranks = [];
        foreach ($files as $file) {
            $parts = self::segments($file);
            $shared = 0;
            while (isset($parts[$shared], $segments[$shared]) && $parts[\count($parts) - 1 - $shared] === $segments[\count($segments) - 1 - $shared]) {
                ++$shared;
            }
            $ranks[$file] = [$shared, $shared - \count($parts)];
        }
        if ([] === $ranks) {
            return [null, 0];
        }

        $best = max($ranks);
        $closest = array_keys($ranks, $best, true);

        return [1 === \count($closest) ? (string) $closest[0] : null, $best[0]];
    }

    // Whether the GEDCOM gives a media as an address on the web rather than as a file
    /** @param array<string, string> $written */
    private static function isWeb(Media $media, array $written): bool
    {
        return 1 === preg_match('#^(?!file:)[a-z][a-z\d+.-]+://#i', $written[$media->getXref()] ?? '');
    }

    // The path each media has in the GEDCOM, as the software wrote it, by the id of its record
    /** @return array<string, string> */
    private function writtenPaths(string $gedcomPath): array
    {
        $paths = [];
        foreach ($this->gedcomParser->parseFile($gedcomPath)['OBJE'] ?? [] as $xref => $node) {
            $paths[$xref] = trim($node->first('FILE')->value ?? '');
        }

        return array_filter($paths, static fn (string $path): bool => '' !== $path);
    }

    // Whether the column of a media holds this path: the name of a file sent by FTP may be in another encoding than UTF-8, which the database refuses
    private static function isStorable(string $path): bool
    {
        return mb_check_encoding($path, 'UTF-8') && mb_strlen($path) <= 500;
    }

    // The media files of the folder and its sub-folders, hidden ones, those no media can hold and those already tied to one left out, by their name as it is compared
    /**
     * @param array<string, mixed> $taken
     *
     * @return array<string, list<string>>
     */
    private function files(string $folder, array $taken): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $files = [];
        $visible = new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), static fn (\SplFileInfo $entry): bool => !str_starts_with($entry->getFilename(), '.'));
        foreach (new \RecursiveIteratorIterator($visible, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            $path = substr($file->getPathname(), \strlen($folder) + 1);
            if ($file->isFile() && !isset($taken[$path]) && self::isStorable($path) && \in_array(strtolower($file->getExtension()), GedzipReader::EXTENSIONS, true)) {
                $files[self::segments($file->getFilename())[0]][] = $path;
            }
        }

        return $files;
    }

    // The paths of the media nothing opens, in name order, an address on the web being no file to send
    /**
     * @param list<Media>           $lost
     * @param array<string, string> $written
     *
     * @return list<string>
     */
    private function missing(array $lost, array $written): array
    {
        $missing = [];
        foreach ($lost as $media) {
            if (!self::isWeb($media, $written) && null === $this->mediaFiles->resolve($media->getPath())) {
                $missing[] = $media->getPath();
            }
        }
        natcasesort($missing);

        return array_values(array_unique($missing));
    }

    // The parts of a path as they are compared: whatever the separator, the case, the way its accents are composed (macOS writes them apart) and the %20 of GEDCOM 7
    /** @return non-empty-list<string> */
    private static function segments(string $path): array
    {
        $path = rawurldecode(str_replace('\\', '/', trim($path)));
        $parts = array_values(array_filter(explode('/', mb_strtolower(normalizer_normalize($path) ?: $path)), static fn (string $part): bool => !\in_array($part, ['', '.', '..'], true)));

        return [] !== $parts ? $parts : [''];
    }
}
