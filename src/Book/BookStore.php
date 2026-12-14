<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The printed books, each named after the fingerprint of its HTML: drawn the first time it is asked for, served as it is afterwards, drawn again only once the tree, the cover or the layout changes what it shows. The fingerprints are cached until an import or the cover changes them, the files staying in the private folder. While one is drawn, a file beside the books tells the step it is at
class BookStore
{
    // The steps of a drawing, in their order, and the mark a failed one leaves
    public const array STEPS = ['tree', 'text', 'pdf'];
    public const string FAILED = 'failed';

    // Raised whenever the way a book is written or drawn changes, so that a fingerprint cached before it is not reused
    private const int VERSION = 7;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookBuilder $bookBuilder,
        private readonly PdfGeneratorInterface $pdfGenerator,
        private readonly LockFactory $lockFactory,
        private readonly TranslatorInterface $translator,
        private readonly BookCover $bookCover,
        private readonly TagAwareCacheInterface $cache,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/prints/' . DrawingFolders::BOOKS)]
        private readonly string $folder,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/thumbnails')]
        private readonly string $thumbnailFolder,
    ) {
    }

    // The path the book of a person has for the tree as it is, drawn or not yet, null when nobody has this xref; its HTML rendered only when the fingerprint is not cached
    public function path(string $xref): ?string
    {
        $book = $this->remember('book', $xref, true, function () use ($xref): ?string {
            $html = $this->bookBuilder->html($xref, FamilyTree::load($this->entityManager));

            return null === $html ? null : $this->name($xref, $html);
        });

        // The name alone read from the cache, a path kept there before the folder was renamed leading nowhere
        return null === $book ? null : $this->folder . '/' . basename($book);
    }

    // The step a drawing of the book is at, null when none runs; FAILED when the last one failed, or was killed (time limit, memory) before it could say so, its step file left behind with nobody drawing
    public function step(string $xref): ?string
    {
        $lock = $this->lock($xref);
        if (!$lock->acquire()) {
            return is_file($this->stepFile($xref)) ? trim((string) file_get_contents($this->stepFile($xref))) : self::STEPS[0];
        }
        $lock->release();

        return is_file($this->stepFile($xref)) ? self::FAILED : null;
    }

    // A failed drawing forgotten, so that the next request draws again
    public function forget(string $xref): void
    {
        if (self::FAILED === $this->step($xref)) {
            new Filesystem()->remove($this->stepFile($xref));
        }
    }

    // The path of the book of a person, drawn when its fingerprint has none yet, null when nobody has this xref. One drawing per person at a time: a second one asked meanwhile waits for it rather than drawing it again
    public function get(string $xref): ?string
    {
        $lock = $this->lock($xref);
        $lock->acquire(true);
        set_time_limit(0);
        $filesystem = new Filesystem();
        try {
            $this->mark($xref, 'tree');
            $tree = FamilyTree::load($this->entityManager);
            $this->mark($xref, 'text');
            $html = $this->bookBuilder->html($xref, $tree);
            $book = $this->remember('book', $xref, false, fn (): ?string => null === $html ? null : $this->name($xref, $html));
            if (null !== $book && !is_file($book)) {
                $this->mark($xref, 'pdf');
                $this->draw((string) $html, $book, $xref);
            }
            $filesystem->remove($this->stepFile($xref));

            return $book;
        } catch (\Throwable $exception) {
            $this->mark($xref, self::FAILED);

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    // The book named after its HTML and the drawing version, the day it is drawn left out
    private function name(string $prefix, string $html): string
    {
        return $this->folder . '/' . $prefix . '-' . substr(hash('sha256', $html . '|' . self::VERSION), 0, 16) . '.pdf';
    }

    // A value computed from the tree and the cover in the reader's language, cached until an import or the cover changes it; computed again and cached anew when not reused
    /** @param \Closure(): ?string $compute */
    private function remember(string $kind, string $xref, bool $reuse, \Closure $compute): ?string
    {
        $scope = $this->bookCover->cacheScope();
        $key = 'genealogy_' . $kind . '_' . hash('xxh128', $xref . '|' . $scope['key'] . '|' . $this->translator->getLocale() . '|' . self::VERSION);

        return $this->cache->get($key, static function (ItemInterface $item) use ($scope, $compute): ?string {
            $item->tag([TreeCacheInvalidator::CACHE_TAG, ...$scope['tags']]);

            return $compute();
        }, $reuse ? null : \INF);
    }

    // The lock one drawing of the book of a person holds
    private function lock(string $xref): SharedLockInterface
    {
        return $this->lockFactory->createLock('c975l-genealogy-book-' . $xref, 300);
    }

    // The file the waiting page reads the step of a drawing from
    private function stepFile(string $xref): string
    {
        return $this->folder . '/' . $xref . '.step';
    }

    // The cover of the book of a person as a PDF of one page, with the fingerprint of its HTML, null when nobody has this xref: the preview of a book stands for it whether the book is drawn or not
    /** @return array{fingerprint: string, pdf: \Closure(): string}|null */
    public function cover(string $xref): ?array
    {
        $fingerprint = $this->remember('cover', $xref, true, function () use ($xref): ?string {
            $html = $this->bookBuilder->cover($xref, FamilyTree::load($this->entityManager));

            return null === $html ? null : substr(hash('sha256', $html . '|' . self::VERSION), 0, 16);
        });

        return null === $fingerprint ? null : ['fingerprint' => $fingerprint, 'pdf' => fn (): string => $this->pdf((string) $this->bookBuilder->cover($xref, FamilyTree::load($this->entityManager)))];
    }

    // The HTML drawn as an A4 PDF dated of the day, its pictures read from the thumbnails folder
    private function pdf(string $html): string
    {
        $createdOn = new \IntlDateFormatter($this->translator->getLocale(), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE)->format(new \DateTimeImmutable());

        return $this->pdfGenerator->renderHtml(str_replace(BookBuilder::CREATED_ON, (string) $createdOn, $html), ['paper' => 'A4', 'basePath' => $this->thumbnailFolder . '/']);
    }

    // The step written for the waiting page to read
    private function mark(string $xref, string $step): void
    {
        new Filesystem()->dumpFile($this->stepFile($xref), $step);
    }

    // The PDF dated of the day, written aside then moved in place so that a reader never meets half a file, and the earlier ones of the same name removed
    private function draw(string $html, string $book, string $prefix): void
    {
        $pdf = $this->pdf($html);

        $filesystem = new Filesystem();
        $filesystem->mkdir($this->folder);
        $filesystem->remove(MediaFiles::versions($this->folder, $prefix, 'pdf'));
        $temporary = $filesystem->tempnam($this->folder, 'book-', '.tmp');
        $filesystem->dumpFile($temporary, $pdf);
        $filesystem->rename($temporary, $book, true);
        $this->cache->delete(self::drawnKey($prefix));
    }

    // The cache key ChartStore keeps the last book drawn of a person under, dropped once another is drawn
    public static function drawnKey(string $xref): string
    {
        return 'c975l_genealogy_book_drawn_' . hash('xxh128', $xref);
    }
}
