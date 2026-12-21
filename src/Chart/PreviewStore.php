<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use Symfony\Component\Filesystem\Filesystem;

// The first page of the documents drawn for a person, shown on the buttons leading to them: the wheel and the trees as one poster, their A4 assembly plans, and the charts the application lists on the sheet, from what their provider gives. Drawn the first time it is asked for as a WebP, named after the file or the cover it shows, the previous one of the same person removed
class PreviewStore
{
    public const string WHEEL = ChartStore::WHEEL;

    public const string WHEEL_SHEETS = ChartStore::WHEEL_SHEETS;

    public const array KINDS = ChartStore::KINDS;

    // Raised whenever the way a preview is drawn changes
    private const int VERSION = 4;

    // Twice the widest a preview is shown at, the width the shop and the catalog list their pictures at
    private const int WIDTH = 430;

    public function __construct(
        private readonly ChartStore $chartStore,
        private readonly TreeFoldersInterface $treeFolders,
    ) {
    }

    // The kinds previewed: the bundle's, then those the application lists on the sheet
    /** @return list<string> */
    public function kinds(): array
    {
        return [...self::KINDS, ...array_map(static fn (PersonChart $chart): string => $chart->kind, array_values(array_filter($this->chartStore->added(), static fn (PersonChart $chart): bool => $chart->listed)))];
    }

    // The preview of a document of a person, null when nobody has this id, the kind is none previewed or Imagick is missing
    public function get(string $kind, string $uid): ?string
    {
        $chart = $this->chartStore->chart($kind);
        if (!\extension_loaded('imagick') || (null === $chart ? !\in_array($kind, self::KINDS, true) : !$chart->listed)) {
            return null;
        }

        $source = null === $chart ? $this->stored($kind, $this->chartStore->get($kind, $uid)) : $this->chartStore->preview($kind, $uid);
        if (null === $source) {
            return null;
        }
        $stem = $source['stem'] ?? $uid;
        $preview = $this->treeFolders->get('thumbnails') . '/' . ($chart->folder ?? DrawingFolders::of($kind)) . '/' . $stem . '-' . $source['fingerprint'] . '.webp';

        return is_file($preview) || $this->draw($source['pdf'], $preview, $stem) ? $preview : null;
    }

    // Removes the previews of the charts named before they were kept per language, those of a kind no longer drawn and the folders of the documents the bundle no longer draws that no application claims, never served again, those of the application's charts left to it
    public function purge(): void
    {
        $folder = $this->treeFolders->get('thumbnails');
        $stale = [...DrawingFolders::leftovers($folder), ...DrawingFolders::retired($folder, $this->chartStore->folders())];
        foreach (DrawingFolders::drawings($folder, ChartStore::KINDS) as $file) {
            if (1 !== preg_match('/-[a-z]{2,3}(_[A-Za-z]{2,4})?-[0-9a-f]{16}\.webp$/', $file->getFilename())) {
                $stale[] = $file;
            }
        }
        new Filesystem()->remove($stale);
    }

    // Removes the steps of the previews and thumbnails that never ended, at the end of a preparation
    public function sweep(): void
    {
        new Filesystem()->remove(DrawingFolders::abandoned($this->treeFolders->get('thumbnails')));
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
