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
use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

// The first page of the documents the bundle draws for a person, shown on the buttons leading to them: the wheel and the trees as one poster, their A4 assembly plans, the cover of the book, drawn alone whether the book is or not. Drawn the first time it is asked for as a WebP, named after the file or the cover it shows, the previous one of the same person removed
class PreviewStore
{
    public const string WHEEL = ChartStore::WHEEL;

    public const string WHEEL_SHEETS = ChartStore::WHEEL_SHEETS;

    public const string BOOK = ChartStore::BOOK;

    public const array KINDS = [...ChartStore::KINDS, self::BOOK];

    // Raised whenever the way a preview is drawn changes
    private const int VERSION = 4;

    // Twice the widest a preview is shown at, the width the shop and the catalog list their pictures at
    private const int WIDTH = 430;

    public function __construct(
        private readonly ChartStore $chartStore,
        private readonly BookStore $bookStore,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/thumbnails')]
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
            default => $this->stored($kind, $this->chartStore->get($kind, $xref)),
        };
        if (null === $source) {
            return null;
        }
        $stem = $source['stem'] ?? $xref;
        $preview = $this->folder . '/' . DrawingFolders::of($kind) . '/' . $stem . '-' . $source['fingerprint'] . '.webp';

        return is_file($preview) || $this->draw($source['pdf'], $preview, $stem) ? $preview : null;
    }

    // Removes the previews of the charts named before they were kept per language and those of a kind no longer drawn, never served again, the covers of the books left alone
    public function purge(): void
    {
        $stale = DrawingFolders::leftovers($this->folder);
        foreach (DrawingFolders::drawings($this->folder, ChartStore::KINDS) as $file) {
            if (1 !== preg_match('/-[a-z]{2,3}(_[A-Za-z]{2,4})?-[0-9a-f]{16}\.webp$/', $file->getFilename())) {
                $stale[] = $file;
            }
        }
        new Filesystem()->remove($stale);
    }

    // Removes the steps of the previews and thumbnails that never ended, at the end of a preparation
    public function sweep(): void
    {
        new Filesystem()->remove(DrawingFolders::abandoned($this->folder));
    }

    // A PDF kept by the charts, its preview named after its person and language, the fingerprint telling the kind as the name of the PDF did, so that those drawn before are kept
    /** @return array{fingerprint: string, pdf: \Closure(): string, stem: string}|null */
    private function stored(string $kind, ?string $pdf): ?array
    {
        return null === $pdf ? null : ['fingerprint' => substr(hash('sha256', $kind . '-' . basename($pdf) . '|' . self::VERSION), 0, 16), 'pdf' => static fn (): string => (string) file_get_contents($pdf), 'stem' => substr(basename($pdf), 0, -\strlen('-0123456789abcdef.pdf'))];
    }

    // The first page written as a WebP, at a resolution drawing it twice as wide as needed whatever the size of the page; the previews of the same document of the person in the same language removed
    /** @param \Closure(): string $pdf */
    private function draw(\Closure $pdf, string $preview, string $stem): bool
    {
        $filesystem = new Filesystem();
        $folder = \dirname($preview);
        $filesystem->mkdir($folder);
        $source = $filesystem->tempnam($folder, 'preview-', '.pdf');
        $temporary = $filesystem->tempnam($folder, 'preview-', '.tmp');
        try {
            $filesystem->dumpFile($source, $pdf());
            $page = new \Imagick();
            $page->pingImage($source . '[0]');
            $resolution = max(10, min(100, (int) ceil(72 * 2 * self::WIDTH / max(1, $page->getImageWidth()))));
            ThumbnailStore::webp($source, self::WIDTH, $resolution)->writeImage($temporary);
            $filesystem->remove([...MediaFiles::versions($folder, $stem, 'jpg'), ...array_diff(MediaFiles::versions($folder, $stem, 'webp'), [$preview])]);
            $filesystem->rename($temporary, $preview, true);
        } catch (\ImagickException) {
            return false;
        } finally {
            $filesystem->remove([$source, $temporary]);
        }

        return true;
    }
}
