<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Media\MediaFiles;
use Symfony\Component\Filesystem\Filesystem;

// A GEDZIP, the zip GEDCOM 7 defines to carry a tree with its media: its GEDCOM read out, then, once imported, each media file written into the media folder where its media look for it
class GedzipReader
{
    // What a media file may be: pictures, documents, sound, video and the text of a transcription, never a script
    public const array EXTENSIONS = ['doc', 'docx', 'gif', 'jpeg', 'jpg', 'mp3', 'mp4', 'odt', 'pdf', 'png', 'tif', 'tiff', 'txt', 'webp'];

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // Whether a file is a zip, judged by its first bytes since an upload keeps no name
    public static function isZip(string $file): bool
    {
        return is_file($file) && is_readable($file) && "PK\x03\x04" === file_get_contents($file, false, null, 0, 4);
    }

    // Writes the GEDCOM the zip holds ("gedcom.ged", or its only .ged) into the file given
    public function gedcom(string $zipPath, string $gedcomPath): void
    {
        $zip = $this->open($zipPath);
        try {
            $gedcom = $this->gedcomEntry($zip) ?? throw new InvalidGedcomException('This GEDZIP holds no GEDCOM.');
            $this->copy($zip, $gedcom, $gedcomPath);
        } finally {
            $zip->close();
        }
    }

    // Writes the media files of the zip into the media folder, once its GEDCOM is imported, and tells how many were written; a file already there with the same size and checksum left alone, an entry that cannot be read skipped, the tree being imported already
    public function media(string $zipPath): int
    {
        $written = 0;
        $zip = $this->open($zipPath);
        try {
            $mediaRoot = (string) $this->configService->get('genealogy-media-root');
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $stat = $zip->statIndex($index);
                $name = (string) ($stat['name'] ?? '');
                $path = RecordMapper::mediaPath($name, $mediaRoot);
                if (false === $stat || str_ends_with($name, '/') || '' === $path || !\in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                    continue;
                }

                $target = $this->mediaFiles->getFolder() . '/' . $path;
                if (!self::same($target, $stat['size'], $stat['crc'])) {
                    try {
                        $this->copy($zip, $name, $target);
                        ++$written;
                    } catch (InvalidGedcomException) {
                        continue;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $written;
    }

    // Whether the file on disk is the entry of the zip, its checksum read only when the sizes match
    private static function same(string $file, int $size, int $crc): bool
    {
        return is_file($file) && filesize($file) === $size && hash_file('crc32b', $file) === \sprintf('%08x', $crc);
    }

    // The zip opened for reading
    private function open(string $zipPath): \ZipArchive
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath, \ZipArchive::RDONLY)) {
            throw new InvalidGedcomException('This file is no readable GEDZIP.');
        }

        return $zip;
    }

    // The entry of the GEDCOM: "gedcom.ged" at the root as GEDCOM 7 names it, otherwise the only .ged of the zip
    private function gedcomEntry(\ZipArchive $zip): ?string
    {
        if (false !== $zip->locateName('gedcom.ged')) {
            return 'gedcom.ged';
        }

        $found = [];
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $name = (string) $zip->getNameIndex($index);
            if ('ged' === strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
                $found[] = $name;
            }
        }

        return 1 === \count($found) ? $found[0] : null;
    }

    // An entry streamed to its file, written aside then moved in place so that a reader never meets half a file, refused when it unpacks to more than it declares: a zip bomb lies about its size, which the room left was checked on
    private function copy(\ZipArchive $zip, string $name, string $target): void
    {
        $size = $zip->statName($name)['size'] ?? null;
        $source = null === $size ? false : $zip->getStream($name);
        if (false === $source) {
            throw new InvalidGedcomException(\sprintf('The entry "%s" of this GEDZIP cannot be read.', $name));
        }

        $filesystem = new Filesystem();
        $filesystem->mkdir(\dirname($target));
        $temporary = $filesystem->tempnam(\dirname($target), 'gedzip-', '.tmp');
        $handle = fopen($temporary, 'w');
        $copied = false === $handle ? false : stream_copy_to_stream($source, $handle, $size + 1);
        fclose($source);
        if (false !== $handle) {
            fclose($handle);
        }
        if (false === $copied || $copied > $size) {
            $filesystem->remove($temporary);

            throw new InvalidGedcomException(\sprintf('The entry "%s" of this GEDZIP unpacks to more than it declares.', $name));
        }
        $filesystem->rename($temporary, $target, true);
    }
}
