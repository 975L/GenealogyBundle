<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\CoverSheet;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\TreeStateInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

// Per-person chart PDFs cached by language, named from import and print style, old ones replaced; app charts kept by their provider
class ChartStore implements TreeStateInterface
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

    public const array CHARTS = [self::WHEEL, ...TreeLayout::KINDS];

    public const array KINDS = [self::WHEEL, self::WHEEL_SHEETS, TreeLayout::ANCESTORS, TreeLayout::ANCESTORS . self::SHEETS, TreeLayout::DESCENDANTS, TreeLayout::DESCENDANTS . self::SHEETS, TreeLayout::HOURGLASS, TreeLayout::HOURGLASS . self::SHEETS, self::IMPLEXES, self::COVER_SHEET];

    // Raised whenever the way a chart is drawn changes
    public const int VERSION = 15;

    // The tree loaded for the last drawing and the import it was read after, kept while the charts of every person are drawn in a row
    private ?FamilyTree $tree = null;

    private string $treeFingerprint = '';

    /** @param iterable<PersonChartProviderInterface> $providers */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
        private readonly TreePdf $treePdf,
        private readonly ImplexPdf $implexPdf,
        private readonly AncestorImplexesPdf $ancestorImplexesPdf,
        private readonly CoverSheet $coverSheet,
        private readonly TranslatorInterface $translator,
        private readonly TreeFoldersInterface $treeFolders,
        #[AutowireIterator(PersonChartProviderInterface::TAG)]
        private readonly iterable $providers = [],
        private readonly ?PrintStyleInterface $printStyle = null,
        private readonly ?PersonQrCode $personQrCode = null,
        private readonly ?WheelPrintProviderInterface $wheelPrints = null,
    ) {
    }

    // Forgets the tree loaded, for another tree read within the same process
    public function reset(): void
    {
        $this->tree = null;
        $this->treeFingerprint = '';
    }

    // The path of a chart of a person, drawn when it is missing; null when nobody has this uid, or for the implexes of someone without a parent
    public function get(string $kind, string $uid): ?string
    {
        $provider = $this->provider($kind);
        if (null !== $provider) {
            return $provider->path($kind, $uid, true);
        }
        $person = \in_array($kind, self::KINDS, true) ? $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid]) : null;
        if (null === $person || (self::IMPLEXES === $kind && null === $person->getFather() && null === $person->getMother())) {
            return null;
        }
        $fingerprint = $this->fingerprint();
        $former = $this->former($kind, $uid);
        $chart = $this->file($kind, $uid, self::version($fingerprint, $former));
        if (!is_file($chart)) {
            $this->draw($kind, $uid, $chart, $fingerprint, $former);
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

    // Already drawn PDFs of a person by kind with dates, drawing none, for the last import in the reader's language
    /** @return array<string, \DateTimeImmutable> */
    public function drawn(string $uid, ?string $fingerprint = null): array
    {
        $fingerprint ??= $this->fingerprint();
        $files = [];
        foreach (self::KINDS as $kind) {
            $files[$kind] = $this->file($kind, $uid, self::version($fingerprint, $this->former($kind, $uid)));
        }
        foreach ($this->added() as $chart) {
            $files[$chart->kind] = (string) $this->ready($chart->kind, $uid);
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

    // Purges charts older than the last import, retired kinds and unclaimed folders, each provider purging its own
    public function purge(): void
    {
        $current = '/-' . substr($this->fingerprint(), 0, 8) . '[0-9a-f]{8}\.pdf$/';
        $folder = $this->treeFolders->get('prints');
        $stale = [...DrawingFolders::leftovers($folder), ...DrawingFolders::retired($folder, $this->folders())];
        foreach (DrawingFolders::drawings($folder, [...self::KINDS, self::IMPLEX]) as $file) {
            if (1 !== preg_match($current, $file->getFilename())) {
                $stale[] = $file;
            }
        }
        new Filesystem()->remove([...$stale, ...$this->previews()]);
        foreach ($this->providers as $provider) {
            $provider->purge();
        }
    }

    // The previews once drawn per person among the thumbnails, in the folder of their kind or right in it, a picture of each kind showing on the buttons since
    /** @return list<string|\SplFileInfo> */
    private function previews(): array
    {
        $folder = $this->treeFolders->get('thumbnails');
        $kinds = array_filter(array_map(static fn (string $name): string => $folder . '/' . $name, array_unique([...array_map(DrawingFolders::of(...), self::KINDS), ...$this->folders()])), is_dir(...));

        return [...DrawingFolders::leftovers($folder), ...DrawingFolders::retired($folder, []), ...array_values($kinds)];
    }

    // The charts the application adds, in the order of their providers
    /** @return list<PersonChart> */
    public function added(): array
    {
        $charts = [];
        foreach ($this->providers as $provider) {
            $charts = [...$charts, ...$provider->charts()];
        }

        return $charts;
    }

    // A chart the application adds, by its kind, null for one of the bundle or unknown
    public function chart(string $kind): ?PersonChart
    {
        return array_find($this->added(), static fn (PersonChart $chart): bool => $kind === $chart->kind);
    }

    // The sub-folders the application keeps its charts in
    /** @return list<string> */
    public function folders(): array
    {
        return array_values(array_unique(array_map(static fn (PersonChart $chart): string => $chart->folder, $this->added())));
    }

    // A chart of the application already drawn, never drawn here, null when it is not or is none of the application
    public function ready(string $kind, string $uid): ?string
    {
        $path = $this->provider($kind)?->path($kind, $uid, false);

        return null !== $path && is_file($path) ? $path : null;
    }

    // Removes the steps of the drawings that never ended, at the end of a preparation
    public function sweep(): void
    {
        new Filesystem()->remove(DrawingFolders::abandoned($this->treeFolders->get('prints')));
    }

    // The former print the sheets of a wheel follow, given by the application, null for any other chart
    private function former(string $kind, string $uid): ?WheelPrint
    {
        return self::WHEEL_SHEETS === $kind ? $this->wheelPrints?->find($uid, $this->translator->getLocale()) : null;
    }

    // What names a chart after its import, its second half told by the former print when there is one, so that it is drawn again once that print changes
    private static function version(string $fingerprint, ?WheelPrint $former): string
    {
        return null === $former ? $fingerprint : substr($fingerprint, 0, 8) . substr(hash('sha256', $fingerprint . $former->layoutKey()), 0, 8);
    }

    // The path of a chart, in the sub-folder of its kind
    private function file(string $kind, string $key, string $fingerprint): string
    {
        return $this->treeFolders->get('prints') . '/' . DrawingFolders::of($kind) . '/' . $this->stem($key) . '-' . $fingerprint . '.pdf';
    }

    // What the files of a chart are named before the import they were drawn after: the id, made safe for a path as the file may hold any, and the language, the folder telling its kind
    private function stem(string $key): string
    {
        return rawurlencode($key) . '-' . $this->translator->getLocale();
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

    // The provider drawing a chart of the application, null for one of the bundle
    private function provider(string $kind): ?PersonChartProviderInterface
    {
        foreach ($this->providers as $provider) {
            foreach ($provider->charts() as $chart) {
                if ($kind === $chart->kind) {
                    return $provider;
                }
            }
        }

        return null;
    }

    // The last import, the drawing version, the style and the QR code of the application, if any, which name the charts, so that a chart drawn before is never served again
    public function fingerprint(): string
    {
        $import = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending])?->getId();

        return substr(hash('sha256', $import . '|' . self::VERSION . $this->printStyle?->name() . '|' . $this->personQrCode?->name()), 0, 16);
    }

    // The chart of a person drawn from the tree read once per import
    private function draw(string $kind, string $uid, string $chart, string $fingerprint, ?WheelPrint $former): void
    {
        $tree = $this->tree($fingerprint);
        $person = $tree->get($uid) ?? throw new \RuntimeException(\sprintf('Nobody has the id "%s".', $uid));
        $sheets = str_ends_with($kind, self::SHEETS);
        $name = $sheets ? substr($kind, 0, -\strlen(self::SHEETS)) : $kind;
        $pdf = match (true) {
            self::IMPLEXES === $kind => $this->ancestorImplexesPdf->pdf($person),
            self::COVER_SHEET === $kind => $this->coverSheet->pdf($person, $tree),
            self::WHEEL === $name => $sheets ? $this->wheelPdf->sheets($person, $former) : $this->wheelPdf->poster($person),
            $sheets => $this->treePdf->sheets($name, $person, $tree),
            default => $this->treePdf->poster($name, $person, $tree),
        };
        $this->write($this->stem($uid), $chart, $pdf);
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
