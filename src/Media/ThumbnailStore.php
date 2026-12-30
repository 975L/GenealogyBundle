<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use Symfony\Component\Filesystem\Filesystem;

// The thumbnails of the media, each named after the fingerprint of its source: made the first time it is asked for, served as it is afterwards, made again only once the file changes
class ThumbnailStore
{
    // Raised whenever the way a thumbnail is drawn changes, so that every one is drawn again
    private const int VERSION = 2;

    private const int WIDTH = 400;

    // The decoder ImageMagick is told to use for each type of picture, never left to choose it from the content
    private const array DECODERS = ['image/gif' => 'gif', 'image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const array EXTENSIONS = ['gif', 'jpeg', 'jpg', 'pdf', 'png', 'webp'];

    // The extension asked for the JPEG a book embeds: WeasyPrint writes a WebP into the PDF as raw pixels, a book weighing five times more
    public const string FOR_BOOK = 'jpg';

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly TreeFoldersInterface $treeFolders,
    ) {
    }

    // The thumbnail of a media file, drawn when it is missing, null when the file is missing or cannot be drawn
    public function get(string $path, string $extension = 'webp'): ?string
    {
        $source = $this->mediaFiles->resolve($path);
        if (null === $source || !self::canDraw($source)) {
            return null;
        }

        $thumbnail = $this->treeFolders->get('thumbnails') . '/' . $this->fingerprint($path, $source) . '.' . (self::FOR_BOOK === $extension ? self::FOR_BOOK : 'webp');
        if (!is_file($thumbnail) && !$this->draw($source, $thumbnail)) {
            return null;
        }

        return $thumbnail;
    }

    // Removes the steps of the thumbnails that never ended, at the end of a preparation
    public function sweep(): void
    {
        new Filesystem()->remove(DrawingFolders::abandoned($this->treeFolders->get('thumbnails')));
    }

    // Removes the thumbnails no media of the list leads to any more, and returns how many went
    /** @param iterable<string> $paths */
    public function prune(iterable $paths): int
    {
        $kept = [];
        foreach ($paths as $path) {
            $source = $this->mediaFiles->resolve($path);
            if (null !== $source) {
                $fingerprint = $this->fingerprint($path, $source);
                $kept[$fingerprint . '.webp'] = true;
                $kept[$fingerprint . '.' . self::FOR_BOOK] = true;
            }
        }

        $removed = 0;
        foreach (glob($this->treeFolders->get('thumbnails') . '/*.{jpg,webp}', \GLOB_BRACE) ?: [] as $file) {
            if (!isset($kept[basename($file)]) && !MediaFiles::isVersion(basename($file))) {
                unlink($file);
                ++$removed;
            }
        }

        return $removed;
    }

    // Whether a thumbnail can be drawn at all: a picture or a PDF, and Imagick on the server
    public static function canDraw(string $file): bool
    {
        return \extension_loaded('imagick') && \in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    // The media path, the size and date of its file and the drawing version: any of them changing names another thumbnail
    private function fingerprint(string $path, string $source): string
    {
        return substr(hash('sha256', implode('|', [$path, (string) filesize($source), (string) filemtime($source), (string) self::VERSION])), 0, 32);
    }

    // The first page or the picture as a JPEG, turned upright, flattened on white and narrowed to $width at most; a PDF read at the resolution given, 100 dpi by default
    /** @throws \ImagickException */
    public static function jpeg(string $source, int $width, int $resolution = 100): \Imagick
    {
        $image = new \Imagick();
        if ('pdf' === strtolower(pathinfo($source, PATHINFO_EXTENSION))) {
            $image->setResolution($resolution, $resolution);
            $image->readImage('pdf:' . $source . '[0]');
        } else {
            $image->readImage(self::decoder($source) . ':' . $source);
            $image->autoOrient();
        }
        $image->setImageBackgroundColor('white');
        $image = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
        if ($image->getImageWidth() > $width) {
            $image->thumbnailImage($width, 0);
        }
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(80);

        return $image;
    }

    // The decoder of a picture, read in its content: an SVG named as a photo would draw any file of the server
    /** @throws \ImagickException */
    private static function decoder(string $source): string
    {
        $type = (string) @mime_content_type((string) preg_replace('/\[\d+\]$/', '', $source));

        return self::DECODERS[$type] ?? throw new \ImagickException('This file is no picture.');
    }

    // The picture drawn by jpeg() as a WebP, lighter for the same look, for the pages
    /** @throws \ImagickException */
    public static function webp(string $source, int $width, int $resolution = 100): \Imagick
    {
        $image = self::jpeg($source, $width, $resolution);
        $image->setImageFormat('webp');

        return $image;
    }

    // The thumbnail drawn as a WebP, or as a JPEG for a book, written aside then moved in place so that a reader never meets half a file
    private function draw(string $source, string $thumbnail): bool
    {
        $filesystem = new Filesystem();
        $temporary = null;
        try {
            $image = str_ends_with($thumbnail, '.webp') ? self::webp($source, self::WIDTH) : self::jpeg($source, self::WIDTH);

            $folder = $this->treeFolders->get('thumbnails');
            $filesystem->mkdir($folder);
            $temporary = $filesystem->tempnam($folder, 'thumbnail-', '.tmp');
            $image->writeImage($temporary);
            $filesystem->rename($temporary, $thumbnail, true);
        } catch (\ImagickException) {
            if (null !== $temporary) {
                $filesystem->remove($temporary);
            }

            return false;
        }

        return true;
    }
}
