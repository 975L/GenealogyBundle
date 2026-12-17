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
use c975L\GenealogyBundle\Book\CoverSheet;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\Implexes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The charts of a person kept as PDF beside the books, the ancestor wheel and the three trees, each as one poster and as A4 sheets, the implexes of their ancestors and their cover sheet, and the drawing of a union of spouses related by blood: drawn once per language, named after the last import, the only other thing a chart changes with, the previous one of the same person and language removed
class ChartStore
{
    public const string WHEEL = 'roue';

    // What the name of a chart printed on A4 sheets ends with
    public const string SHEETS = '-a4';

    public const string WHEEL_SHEETS = self::WHEEL . self::SHEETS;

    // The drawing of a union of spouses related by blood, named after the union
    public const string IMPLEX = 'implexe';

    // How far the ancestors of a person fold onto themselves, drawn for someone with a parent only
    public const string IMPLEXES = 'implexes';

    // The sheet to slip in front of the papers of a person
    public const string COVER_SHEET = 'garde';

    // The book of a person, drawn by BookStore beside the charts and named after its xref alone
    public const string BOOK = 'livre';

    public const array CHARTS = [self::WHEEL, ...TreeLayout::KINDS];

    public const array KINDS = [self::WHEEL, self::WHEEL_SHEETS, TreeLayout::ANCESTORS, TreeLayout::ANCESTORS . self::SHEETS, TreeLayout::DESCENDANTS, TreeLayout::DESCENDANTS . self::SHEETS, TreeLayout::HOURGLASS, TreeLayout::HOURGLASS . self::SHEETS, self::IMPLEXES, self::COVER_SHEET];

    // Raised whenever the way a chart is drawn changes
    private const int VERSION = 8;

    // The tree loaded for the last drawing and the import it was read after, kept while the charts of every person are drawn in a row
    private ?FamilyTree $tree = null;

    private string $treeFingerprint = '';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
        private readonly TreePdf $treePdf,
        private readonly ImplexPdf $implexPdf,
        private readonly AncestorImplexesPdf $ancestorImplexesPdf,
        private readonly CoverSheet $coverSheet,
        private readonly TranslatorInterface $translator,
        private readonly TagAwareCacheInterface $cache,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/prints')]
        private readonly string $folder,
    ) {
    }

    // The path of a chart of a person, drawn when it is missing; null when nobody has this xref, or for the implexes of someone without a parent
    public function get(string $kind, string $xref): ?string
    {
        $person = \in_array($kind, self::KINDS, true) ? $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) : null;
        if (null === $person || (self::IMPLEXES === $kind && null === $person->getFather() && null === $person->getMother())) {
            return null;
        }
        $fingerprint = $this->fingerprint();
        $chart = $this->file($kind, $xref, $fingerprint);
        if (!is_file($chart)) {
            $this->draw($kind, $xref, $chart, $fingerprint);
        }

        return $chart;
    }

    // The path of the drawing of a union, drawn when it is missing; null when no union has this xref or its spouses are not related by blood
    public function implex(string $xref): ?string
    {
        $fingerprint = $this->fingerprint();
        $chart = $this->file(self::IMPLEX, $xref, $fingerprint);
        if (is_file($chart)) {
            return $chart;
        }
        $implex = Implexes::find($this->tree($fingerprint), $xref);
        if (null === $implex) {
            return null;
        }
        $this->write($this->stem($xref), $chart, $this->implexPdf->poster($implex['family'], $implex['kinship']));

        return $chart;
    }

    // The PDF of a person already drawn and when, by kind, none drawn here: the charts of the last import in the reader's language, the fingerprint given by a caller already holding it, and the book as last drawn, which the preparation draws again after an import
    /** @return array<string, \DateTimeImmutable> */
    public function drawn(string $xref, ?string $fingerprint = null): array
    {
        $fingerprint ??= $this->fingerprint();
        $files = [];
        $books = $this->folder . '/' . DrawingFolders::BOOKS;
        foreach (self::KINDS as $kind) {
            $files[$kind] = $this->file($kind, $xref, $fingerprint);
        }

        // The book found once in a folder of thousands of files, then kept until BookStore draws another
        $book = basename($this->cache->get(BookStore::drawnKey($xref), static fn (): string => MediaFiles::versions($books, $xref, 'pdf')[0] ?? ''));
        if ('' !== $book) {
            $files[self::BOOK] = $books . '/' . $book;
        }

        // A file gone meanwhile, or never drawn, is left out
        $drawn = [];
        foreach ($files as $kind => $file) {
            $time = @filemtime($file);
            if (false !== $time) {
                $drawn[$kind] = new \DateTimeImmutable()->setTimestamp($time);
            }
        }

        return $drawn;
    }

    // Removes the charts drawn before the last import, whatever their person or language, and every one of a kind no longer drawn, the books beside them left alone
    public function purge(): void
    {
        $current = '-' . $this->fingerprint() . '.pdf';
        $stale = DrawingFolders::leftovers($this->folder);
        foreach (DrawingFolders::drawings($this->folder, [...self::KINDS, self::IMPLEX]) as $file) {
            if (!str_ends_with($file->getFilename(), $current)) {
                $stale[] = $file;
            }
        }
        new Filesystem()->remove($stale);
    }

    // Removes the steps of the drawings that never ended, at the end of a preparation
    public function sweep(): void
    {
        new Filesystem()->remove(DrawingFolders::abandoned($this->folder));
    }

    // The path of a chart, in the sub-folder of its kind
    private function file(string $kind, string $xref, string $fingerprint): string
    {
        return $this->folder . '/' . DrawingFolders::of($kind) . '/' . $this->stem($xref) . '-' . $fingerprint . '.pdf';
    }

    // What the files of a chart are named before the import they were drawn after: the id and the language it is written in, the folder telling its kind
    private function stem(string $xref): string
    {
        return $xref . '-' . $this->translator->getLocale();
    }

    // The tree read once per import, loaded only when a chart is drawn
    private function tree(string $fingerprint): FamilyTree
    {
        if (null === $this->tree || $fingerprint !== $this->treeFingerprint) {
            $this->tree = FamilyTree::load($this->entityManager, true);
            $this->treeFingerprint = $fingerprint;
        }

        return $this->tree;
    }

    // The last import and the drawing version, which names the charts and, in their address, their previews, so that a browser never keeps one drawn before
    public function fingerprint(): string
    {
        $import = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending])?->getId();

        return substr(hash('sha256', $import . '|' . self::VERSION), 0, 16);
    }

    // The chart of a person drawn from the tree read once per import
    private function draw(string $kind, string $xref, string $chart, string $fingerprint): void
    {
        $tree = $this->tree($fingerprint);
        $person = $tree->get($xref) ?? throw new \RuntimeException(\sprintf('Nobody has the id "%s".', $xref));
        $sheets = str_ends_with($kind, self::SHEETS);
        $name = $sheets ? substr($kind, 0, -\strlen(self::SHEETS)) : $kind;
        $pdf = match (true) {
            self::IMPLEXES === $kind => $this->ancestorImplexesPdf->pdf($person),
            self::COVER_SHEET === $kind => $this->coverSheet->pdf($person, $tree),
            self::WHEEL === $name => $sheets ? $this->wheelPdf->sheets($person) : $this->wheelPdf->poster($person),
            $sheets => $this->treePdf->sheets($name, $person, $tree),
            default => $this->treePdf->poster($name, $person, $tree),
        };
        $this->write($this->stem($xref), $chart, $pdf);
    }

    // A chart written aside then moved in place, so that a reader never meets half a file nor none while another drawing ends, its previous versions removed
    private function write(string $stem, string $chart, string $pdf): void
    {
        $filesystem = new Filesystem();
        $folder = \dirname($chart);
        $filesystem->mkdir($folder);
        $temporary = $filesystem->tempnam($folder, 'chart-', '.tmp');
        try {
            $filesystem->dumpFile($temporary, $pdf);
            $filesystem->remove(array_diff(MediaFiles::versions($folder, $stem, 'pdf'), [$chart]));
            $filesystem->rename($temporary, $chart, true);
        } finally {
            $filesystem->remove($temporary);
        }
    }
}
