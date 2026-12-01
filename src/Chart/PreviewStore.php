<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

// The first page of the documents the bundle draws for a person, shown on the buttons leading to them: the wheel as one poster, its A4 assembly plan, the cover of the book, drawn alone whether the book is or not. Drawn the first time it is asked for as a WebP, named after the file or the cover it shows, the previous one of the same person removed
class PreviewStore
{
    public const string WHEEL = WheelStore::WHEEL;

    public const string WHEEL_SHEETS = WheelStore::WHEEL_SHEETS;

    public const string BOOK = 'livre';

    public const string SHEET = 'fiche';

    public const array KINDS = [self::WHEEL, self::WHEEL_SHEETS, self::BOOK, self::SHEET];

    // Raised whenever the way a preview is drawn changes
    private const int VERSION = 3;

    // Twice the widest a preview is shown at, the width the shop and the catalog list their pictures at
    private const int WIDTH = 430;

    public function __construct(
        private readonly WheelStore $wheelStore,
        private readonly BookStore $bookStore,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/vignettes/apercus')]
        private readonly string $folder,
    ) {
    }

    // The preview of a document of a person, null when nobody has this id or Imagick is missing
    public function get(string $kind, string $xref): ?string
    {
        if (!\in_array($kind, self::KINDS, true) || !\extension_loaded('imagick')) {
            return null;
        }

        $source = match ($kind) {
            self::BOOK => $this->bookStore->cover($xref),
            self::SHEET => $this->stored($this->bookStore->sheet($xref)),
            default => $this->stored($this->wheelStore->get($kind, $xref)),
        };
        if (null === $source) {
            return null;
        }
        $preview = $this->folder . '/' . $kind . '-' . $xref . '-' . $source['fingerprint'] . '.webp';

        return is_file($preview) || $this->draw($source['pdf'], $preview, $kind, $xref) ? $preview : null;
    }

    // A PDF kept by the books or the wheels, named after its own file
    /** @return array{fingerprint: string, pdf: \Closure(): string}|null */
    private function stored(?string $pdf): ?array
    {
        return null === $pdf ? null : ['fingerprint' => substr(hash('sha256', basename($pdf) . '|' . self::VERSION), 0, 16), 'pdf' => static fn (): string => (string) file_get_contents($pdf)];
    }

    // The first page written as a WebP, at a resolution drawing it twice as wide as needed whatever the size of the page; the previews of the same document of the person removed
    /** @param \Closure(): string $pdf */
    private function draw(\Closure $pdf, string $preview, string $kind, string $xref): bool
    {
        $filesystem = new Filesystem();
        $filesystem->mkdir($this->folder);
        $source = $filesystem->tempnam($this->folder, 'preview-', '.pdf');
        $temporary = $filesystem->tempnam($this->folder, 'preview-', '.tmp');
        try {
            $filesystem->dumpFile($source, $pdf());
            $page = new \Imagick();
            $page->pingImage($source . '[0]');
            $resolution = max(10, min(100, (int) ceil(72 * 2 * self::WIDTH / max(1, $page->getImageWidth()))));
            ThumbnailStore::webp($source, self::WIDTH, $resolution)->writeImage($temporary);
            $filesystem->remove([...MediaFiles::versions($this->folder, $kind . '-' . $xref, 'jpg'), ...array_diff(MediaFiles::versions($this->folder, $kind . '-' . $xref, 'webp'), [$preview])]);
            $filesystem->rename($temporary, $preview, true);
        } catch (\ImagickException) {
            return false;
        } finally {
            $filesystem->remove([$source, $temporary]);
        }

        return true;
    }
}
