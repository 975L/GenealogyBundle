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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The trees of a person drawn sideways as a PDF to print, by SheetPrinter: all their ancestors, all their descendants, or both as an hourglass, on one A4 page when it holds on it, otherwise as one poster or as A4 sheets to put together
class TreePdf
{
    // Room around the tree, and above it for the title
    private const float PADDING = 12.0;

    private const float TITLE = 16.0;

    private const float TITLE_SIZE = 8.0;

    private const float SOSA_SIZE = 3.0;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SheetPrinter $sheetPrinter,
        private readonly EventActs $eventActs,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // One A4 page when the tree holds on it, reduced only as much as needed, one page as large as the tree otherwise
    public function poster(string $kind, Person $person, FamilyTree $tree): string
    {
        return $this->sheetPrinter->poster($this->drawing($kind, $person, $tree));
    }

    // Whether the tree needs several A4 sheets, holding on one page otherwise
    public function needsSheets(string $kind, Person $person, FamilyTree $tree): bool
    {
        return $this->sheetPrinter->needsSheets($this->drawing($kind, $person, $tree));
    }

    // The assembly plan, then every sheet of the grid; the one A4 page of the poster for a tree holding on it
    public function sheets(string $kind, Person $person, FamilyTree $tree): string
    {
        return $this->sheetPrinter->sheets($this->drawing($kind, $person, $tree));
    }

    // The boxes, their lines and the title, in the box holding them all, widened when the title is wider than the tree
    private function drawing(string $kind, Person $person, FamilyTree $tree): ChartDrawing
    {
        $layout = TreeLayout::of($kind, $person, $tree, $this->trans(...), fn (Person | Family $record, string $date): ?string => $this->eventActs->url($record, $date, true));
        $canvas = new PdfCanvas();
        $canvas->strokeColor([0.45, 0.45, 0.45], 0.3);
        foreach ($layout->links as [$x0, $y0, $x1, $y1]) {
            $canvas->line($x0, $y0, $x1, $y1);
        }
        foreach ($layout->boxes as $box) {
            $canvas->fillColor($box['rgb'])->strokeColor([0.4, 0.4, 0.4], 0.2)->rectangle($box['x'], $box['y'], $layout->boxWidth, $layout->boxHeight, 'B');
            // The name leading to the person's sheet, the ticks of the lines below leading to their records
            $canvas->fillColor([0.0, 0.0, 0.0])->link($box['x'], $box['y'], $layout->boxWidth, TreeLayout::baseline(0) + TreeLayout::NAME_SIZE * 0.3, $this->urlGenerator->generate('genealogy_person', ['xref' => $box['xref']], UrlGeneratorInterface::ABSOLUTE_URL));
            foreach ($box['lines'] as $index => $line) {
                $this->line($canvas, $line, $box['x'] + 2, $box['y'] + TreeLayout::baseline($index));
            }
        }

        [$left, $top, $right, $bottom] = $layout->extent;
        $title = $this->trans(match ($kind) {
            TreeLayout::ANCESTORS => 'chart.tree_title_ascendants',
            TreeLayout::DESCENDANTS => 'chart.tree_title_descendants',
            default => 'chart.tree_title_sablier',
        }, ['%name%' => $person->getFullName()]);
        // The Sosa numbers explained under the title of a tree showing them, leading to more
        $sosa = TreeLayout::DESCENDANTS === $kind ? '' : $this->trans('chart.sosa_legend');
        $width = max($right - $left, PdfCanvas::textWidth($title, self::TITLE_SIZE, true), PdfCanvas::textWidth($sosa, self::SOSA_SIZE));
        $bounds = [$left - self::PADDING, $top - self::PADDING - self::TITLE, $left + $width + self::PADDING, $bottom + self::PADDING];
        $canvas->text($title, $left, $top - self::TITLE / 2, self::TITLE_SIZE, 0, true, 'start');
        if ('' !== $sosa) {
            $canvas->linkedText($sosa, $left, $top - self::TITLE / 2 + 5, self::SOSA_SIZE, 'start', $this->trans('chart.sosa_url'));
        }

        return new ChartDrawing($canvas, $bounds, TreeLayout::DETAIL_SIZE);
    }

    // A line of a box, its texts one after the other and a tick leading to its record where a record attests a date
    /** @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line */
    private function line(PdfCanvas $canvas, array $line, float $x, float $y): void
    {
        foreach ($line['parts'] as $part) {
            if (isset($part['act'])) {
                $canvas->tick($x, $y, $line['size'], TreeLayout::TICK_COLOR)->link($x, $y - $line['size'], $line['size'], $line['size'] * 1.3, $part['act']);
                $x += $line['size'];
                continue;
            }
            $canvas->text($part['text'] ?? '', $x, $y, $line['size'], 0, $line['bold'], 'start');
            $x += PdfCanvas::textWidth($part['text'] ?? '', $line['size'], $line['bold']);
        }
    }

    // A text of the bundle's domain
    /** @param array<string, int|string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
