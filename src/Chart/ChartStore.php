<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\Implexes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

// The charts of a person kept as PDF beside the books, the ancestor wheel and the three trees, each as one poster and as A4 sheets, and the drawing of a union of spouses related by blood: drawn once per language, named after the last import, the only other thing a chart changes with, the previous one of the same person and language removed
class ChartStore
{
    public const string WHEEL = 'roue';

    // What the name of a chart printed on A4 sheets ends with
    public const string SHEETS = '-a4';

    public const string WHEEL_SHEETS = self::WHEEL . self::SHEETS;

    // The drawing of a union of spouses related by blood, named after the union
    public const string IMPLEX = 'implexe';

    public const array CHARTS = [self::WHEEL, ...TreeLayout::KINDS];

    public const array KINDS = [self::WHEEL, self::WHEEL_SHEETS, TreeLayout::ANCESTORS, TreeLayout::ANCESTORS . self::SHEETS, TreeLayout::DESCENDANTS, TreeLayout::DESCENDANTS . self::SHEETS, TreeLayout::HOURGLASS, TreeLayout::HOURGLASS . self::SHEETS];

    // Raised whenever the way a chart is drawn changes
    private const int VERSION = 7;

    // The tree loaded for the last drawing and the import it was read after, kept while the charts of every person are drawn in a row
    private ?FamilyTree $tree = null;

    private string $treeFingerprint = '';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
        private readonly TreePdf $treePdf,
        private readonly ImplexPdf $implexPdf,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/livres')]
        private readonly string $folder,
    ) {
    }

    // The path of a chart of a person, drawn when it is missing; null when nobody has this xref
    public function get(string $kind, string $xref): ?string
    {
        if (!\in_array($kind, self::KINDS, true) || null === $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref])) {
            return null;
        }
        $fingerprint = $this->fingerprint();
        $stem = $this->stem($kind, $xref);
        $chart = $this->folder . '/' . $stem . '-' . $fingerprint . '.pdf';
        if (!is_file($chart)) {
            $this->draw($kind, $xref, $stem, $chart, $fingerprint);
        }

        return $chart;
    }

    // The path of the drawing of a union, drawn when it is missing; null when no union has this xref or its spouses are not related by blood
    public function implex(string $xref): ?string
    {
        $fingerprint = $this->fingerprint();
        $stem = $this->stem(self::IMPLEX, $xref);
        $chart = $this->folder . '/' . $stem . '-' . $fingerprint . '.pdf';
        if (is_file($chart)) {
            return $chart;
        }
        $implex = Implexes::find($this->tree($fingerprint), $xref);
        if (null === $implex) {
            return null;
        }
        $this->write($stem, $chart, $this->implexPdf->poster($implex['family'], $implex['kinship']));

        return $chart;
    }

    // Removes the charts drawn before the last import, whatever their person or language, the books beside them left alone
    public function purge(): void
    {
        $current = '-' . $this->fingerprint() . '.pdf';
        $pattern = '/^(' . implode('|', array_map(static fn (string $kind): string => preg_quote($kind, '/'), [...self::KINDS, self::IMPLEX])) . ')-.+-[0-9a-f]{16}\\.pdf$/';
        $stale = [];
        foreach (MediaFiles::entries($this->folder) as $entry) {
            if ($entry->isFile() && 1 === preg_match($pattern, $entry->getFilename()) && !str_ends_with($entry->getFilename(), $current)) {
                $stale[] = $entry->getPathname();
            }
        }
        new Filesystem()->remove($stale);
    }

    // The name a chart is handed over under, "roue-I1.pdf", its A4 sheets "roue-I1-a4.pdf"
    public static function fileName(string $kind, string $xref): string
    {
        $sheets = str_ends_with($kind, self::SHEETS);

        return ($sheets ? substr($kind, 0, -\strlen(self::SHEETS)) : $kind) . '-' . $xref . ($sheets ? self::SHEETS : '') . '.pdf';
    }

    // What the files of a chart are named before the import they were drawn after: its kind, the id and the language it is written in
    private function stem(string $kind, string $xref): string
    {
        return $kind . '-' . $xref . '-' . $this->translator->getLocale();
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
    private function draw(string $kind, string $xref, string $stem, string $chart, string $fingerprint): void
    {
        $tree = $this->tree($fingerprint);
        $person = $tree->get($xref) ?? throw new \RuntimeException(\sprintf('Nobody has the id "%s".', $xref));
        $sheets = str_ends_with($kind, self::SHEETS);
        $name = $sheets ? substr($kind, 0, -\strlen(self::SHEETS)) : $kind;
        $pdf = match (true) {
            self::WHEEL === $name => $sheets ? $this->wheelPdf->sheets($person) : $this->wheelPdf->poster($person),
            $sheets => $this->treePdf->sheets($name, $person, $tree),
            default => $this->treePdf->poster($name, $person, $tree),
        };
        $this->write($stem, $chart, $pdf);
    }

    // A chart written aside then moved in place, so that a reader never meets half a file nor none while another drawing ends, its previous versions removed
    private function write(string $stem, string $chart, string $pdf): void
    {
        $filesystem = new Filesystem();
        $filesystem->mkdir($this->folder);
        $temporary = $filesystem->tempnam($this->folder, 'chart-', '.tmp');
        try {
            $filesystem->dumpFile($temporary, $pdf);
            $filesystem->remove(array_diff(MediaFiles::versions($this->folder, $stem, 'pdf'), [$chart]));
            $filesystem->rename($temporary, $chart, true);
        } finally {
            $filesystem->remove($temporary);
        }
    }
}
