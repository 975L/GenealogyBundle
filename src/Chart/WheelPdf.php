<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Person;
use Symfony\Contracts\Translation\TranslatorInterface;

// The ancestor wheel of a person as a PDF to print: one A4 page when it holds on it, reduced only as much as needed, otherwise either one poster at its real size, or A4 sheets meant to overlap, each trimmed on its top and left edges only and laid over the glue strips of the sheets before it, after an assembly plan
class WheelPdf
{
    // Sheet layout (mm): a margin cut off on top and left, the glue strip right and bottom, the printer's own border
    private const float CUT = 12.0;
    private const float GLUE = 12.0;
    private const float BORDER = 5.0;

    // Room around the wheel, above it for the title and below it for the legend
    private const float PADDING = 12.0;
    private const float TITLE = 26.0;
    private const float LEGEND = 36.0;

    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    // The smallest text a wheel reduced to hold on one A4 page may keep (mm, about 4.5 pt once printed), beyond which it is printed at its real size on several
    public const float MIN_A4_TEXT = 1.6;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    // One A4 page when the wheel holds on it, reduced only as much as needed, one page as large as the wheel otherwise
    public function poster(Person $person): string
    {
        [$canvas, $bounds, $smallest] = $this->wheel($person);
        $document = new PdfDocument();
        $form = $document->addForm($canvas, ...$bounds);
        $width = $bounds[2] - $bounds[0];
        $height = $bounds[3] - $bounds[1];
        $a4 = self::a4($width, $height, $smallest);
        if (null === $a4) {
            $document->addPage(new PdfCanvas()->transform(1, 0, 0, 1, -$bounds[0], -$bounds[1])->form($form), $width, $height);

            return $document->output();
        }

        // Centred on the page at the scale found
        $left = ($a4['width'] - $width * $a4['scale']) / 2;
        $top = ($a4['height'] - $height * $a4['scale']) / 2;
        $document->addPage(new PdfCanvas()->transform($a4['scale'], 0, 0, $a4['scale'], $left - $bounds[0] * $a4['scale'], $top - $bounds[1] * $a4['scale'])->form($form), $a4['width'], $a4['height']);

        return $document->output();
    }

    // Whether the wheel needs several A4 sheets, holding on one page otherwise
    public function needsSheets(Person $person): bool
    {
        [, $bounds, $smallest] = $this->wheel($person);

        return null === self::a4($bounds[2] - $bounds[0], $bounds[3] - $bounds[1], $smallest);
    }

    // The assembly plan, then every sheet of the grid, row by row; the one A4 page of the poster for a wheel holding on it
    public function sheets(Person $person): string
    {
        [$canvas, $bounds, $smallest] = $this->wheel($person);
        if (null !== self::a4($bounds[2] - $bounds[0], $bounds[3] - $bounds[1], $smallest)) {
            return $this->poster($person);
        }
        $document = new PdfDocument();
        $form = $document->addForm($canvas, ...$bounds);
        $grid = $this->grid($bounds[2] - $bounds[0], $bounds[3] - $bounds[1]);
        $this->planPage($document, $form, $bounds, $grid);
        for ($row = 0; $row < $grid['rows']; ++$row) {
            for ($column = 0; $column < $grid['columns']; ++$column) {
                $this->sheetPage($document, $form, $bounds, $grid, $column, $row);
            }
        }

        return $document->output();
    }

    // The wheel drawn around its centre, its title and legend, the box holding them all and the size of its smallest text
    private function wheel(Person $person): array
    {
        $tree = AncestorTree::of($person);
        $layout = WheelLayout::of($tree, fn (int $number): string => $this->trans('chart.sosa', ['%number%' => $number]));
        $canvas = new PdfCanvas();
        $smallest = PHP_FLOAT_MAX;
        foreach ($layout->cells as $cell) {
            $canvas->fillColor($cell->rgb)->strokeColor([0.4, 0.4, 0.4], 0.15)->sector(0, 0, $cell->innerRadius, $cell->outerRadius, $cell->fromAngle, $cell->toAngle);
            foreach ($cell->texts as $text) {
                $smallest = min($smallest, $text->size);
                $canvas->fillColor([0.0, 0.0, 0.0])->text($text->text, $text->x, $text->y, $text->size, $text->degrees, $text->bold);
            }
        }
        foreach ($layout->borders as $border) {
            $canvas->strokeColor([0.13, 0.13, 0.13], $border->width);
            if ($border->isArc()) {
                $canvas->sector(0, 0, $border->fromRadius, $border->fromRadius, $border->fromAngle, $border->toAngle, true);
                continue;
            }
            $canvas->line($border->fromRadius * cos($border->fromAngle), $border->fromRadius * sin($border->fromAngle), $border->toRadius * cos($border->fromAngle), $border->toRadius * sin($border->fromAngle));
        }
        // The box widened when the title is wider than the wheel, a small one having only a generation or two
        [$left, $top, $right, $bottom] = $layout->extent;
        $title = $this->trans('chart.title', ['%name%' => $person->getFullName()]);
        $half = PdfCanvas::textWidth($title, 12, true) / 2 + self::PADDING;
        $bounds = [min($left - self::PADDING, -$half), $top - self::PADDING - self::TITLE, max($right + self::PADDING, $half), $bottom + self::PADDING + self::LEGEND];
        $canvas->fillColor([0.0, 0.0, 0.0])->text($title, 0, $bounds[1] + 18, 12, 0, true);
        $this->legend($canvas, $tree, $bounds[0] + 12, $bounds[3] - self::LEGEND);

        return [$canvas, $bounds, $smallest];
    }

    // One line per grandparent's branch, with its hue
    private function legend(PdfCanvas $canvas, AncestorTree $tree, float $x, float $y): void
    {
        foreach (array_keys(WheelLayout::HUES) as $index => $number) {
            if (!$tree->has($number)) {
                continue;
            }
            $person = $tree->people[$number];
            $canvas->fillColor(WheelLayout::hsl(WheelLayout::HUES[$number], 0.45, 0.76))->strokeColor([0.27, 0.27, 0.27], 0.3)->rectangle($x, $y + $index * 8, 10, 6, 'B');
            $canvas->fillColor([0.0, 0.0, 0.0])->text($this->trans('chart.legend', ['%name%' => $person->getFullName(), '%number%' => $number]), $x + 13, $y + $index * 8 + 4.8, 4.5, 0, false, 'start');
        }
    }

    // The A4 page, portrait or landscape, a wheel of this size holds on within the printer's border, at its real size or reduced as long as its smallest text keeps MIN_A4_TEXT, the larger scale winning; null when neither holds it
    /** @return array{width: float, height: float, scale: float}|null */
    private static function a4(float $width, float $height, float $smallest): ?array
    {
        $best = null;
        foreach ([[210.0, 297.0], [297.0, 210.0]] as [$pageWidth, $pageHeight]) {
            $scale = min(1.0, ($pageWidth - 2 * self::BORDER) / $width, ($pageHeight - 2 * self::BORDER) / $height);
            if ($smallest * $scale >= self::MIN_A4_TEXT && (null === $best || $scale > $best['scale'])) {
                $best = ['width' => $pageWidth, 'height' => $pageHeight, 'scale' => $scale];
            }
        }

        return $best;
    }

    // A4 portrait or landscape, whichever needs fewer sheets, and how many of them across and down
    private function grid(float $width, float $height): array
    {
        $best = null;
        foreach ([[210.0, 297.0], [297.0, 210.0]] as [$pageWidth, $pageHeight]) {
            $tileWidth = $pageWidth - self::CUT - self::GLUE - self::BORDER;
            $tileHeight = $pageHeight - self::CUT - self::GLUE - self::BORDER;
            $grid = [
                'pageWidth' => $pageWidth,
                'pageHeight' => $pageHeight,
                'tileWidth' => $tileWidth,
                'tileHeight' => $tileHeight,
                'columns' => (int) ceil($width / $tileWidth),
                'rows' => (int) ceil($height / $tileHeight),
            ];
            // The wheel centred on the grid, its blank shared on every side
            $grid['offsetX'] = ($grid['columns'] * $tileWidth - $width) / 2;
            $grid['offsetY'] = ($grid['rows'] * $tileHeight - $height) / 2;
            if (null === $best || $grid['columns'] * $grid['rows'] < $best['columns'] * $best['rows']) {
                $best = $grid;
            }
        }

        return $best;
    }

    // The whole wheel in miniature on an A4 portrait page, the grid of sheets over it and how to put them together
    private function planPage(PdfDocument $document, string $form, array $bounds, array $grid): void
    {
        $gridWidth = $grid['columns'] * $grid['tileWidth'];
        $gridHeight = $grid['rows'] * $grid['tileHeight'];
        $scale = min(190 / $gridWidth, 240 / $gridHeight);
        $left = (210 - $gridWidth * $scale) / 2;
        $top = 44.0;
        $canvas = new PdfCanvas();
        $canvas->fillColor([0.0, 0.0, 0.0])->text($this->trans('chart.plan_title', ['%columns%' => $grid['columns'], '%rows%' => $grid['rows']]), 105, 16, 7, 0, true);
        foreach (['chart.plan_help_1', 'chart.plan_help_2', 'chart.plan_help_3'] as $index => $key) {
            $canvas->text($this->trans($key), 105, 25 + $index * 5, 3.4);
        }
        $canvas->save()->transform($scale, 0, 0, $scale, $left + ($grid['offsetX'] - $bounds[0]) * $scale, $top + ($grid['offsetY'] - $bounds[1]) * $scale)->form($form)->restore();
        $canvas->strokeColor([0.8, 0.0, 0.0], 0.3)->fillColor([0.8, 0.0, 0.0]);
        for ($row = 0; $row < $grid['rows']; ++$row) {
            for ($column = 0; $column < $grid['columns']; ++$column) {
                $x = $left + $column * $grid['tileWidth'] * $scale;
                $y = $top + $row * $grid['tileHeight'] * $scale;
                $canvas->rectangle($x, $y, $grid['tileWidth'] * $scale, $grid['tileHeight'] * $scale, 'S');
                $canvas->text(self::LETTERS[$column] . ($row + 1), $x + 2, $y + 5, 4, 0, true, 'start');
            }
        }
        $document->addPage($canvas, 210, 297);
    }

    // One sheet: its share of the wheel with the glue strips beyond it, the cut lines on top and left, and where it goes
    private function sheetPage(PdfDocument $document, string $form, array $bounds, array $grid, int $column, int $row): void
    {
        $tileWidth = $grid['tileWidth'];
        $tileHeight = $grid['tileHeight'];
        $lastColumn = $grid['columns'] - 1 === $column;
        $lastRow = $grid['rows'] - 1 === $row;
        $canvas = new PdfCanvas();
        $canvas->save()->clip(self::CUT, self::CUT, $tileWidth + self::GLUE, $tileHeight + self::GLUE)
            ->transform(1, 0, 0, 1, self::CUT - $column * $tileWidth + $grid['offsetX'] - $bounds[0], self::CUT - $row * $tileHeight + $grid['offsetY'] - $bounds[1])
            ->form($form)->restore();
        $this->glueStrips($canvas, $column, $row, $tileWidth, $tileHeight, $lastColumn, $lastRow);

        // Cut lines only where the sheet covers another one
        $canvas->strokeColor([0.0, 0.0, 0.0], 0.3);
        if ($row > 0) {
            $canvas->line(0, self::CUT, $grid['pageWidth'], self::CUT);
        }
        if ($column > 0) {
            $canvas->line(self::CUT, 0, self::CUT, $grid['pageHeight']);
        }
        $key = match (true) {
            $row > 0 && $column > 0 => 'chart.sheet_cut_both',
            $row > 0 => 'chart.sheet_cut_top',
            $column > 0 => 'chart.sheet_cut_left',
            default => 'chart.sheet_cut_none',
        };
        $canvas->fillColor([0.0, 0.0, 0.0])->text(self::LETTERS[$column] . ($row + 1), self::CUT + 2, self::CUT - 4, 5, 0, true, 'start');
        $canvas->text($this->trans($key) . ' · ' . $this->trans('chart.sheet_position', [
            '%row%' => $row + 1,
            '%column%' => self::LETTERS[$column],
            '%number%' => $row * $grid['columns'] + $column + 1,
            '%total%' => $grid['columns'] * $grid['rows'],
        ]), self::CUT + 16, self::CUT - 4, 3, 0, false, 'start');
        $document->addPage($canvas, $grid['pageWidth'], $grid['pageHeight']);
    }

    // Greyed strips right and bottom, where the next sheets come over, each naming the sheet laid on it
    private function glueStrips(PdfCanvas $canvas, int $column, int $row, float $tileWidth, float $tileHeight, bool $lastColumn, bool $lastRow): void
    {
        if (!$lastColumn) {
            $canvas->save()->fillColor([0.0, 0.0, 0.0], true)->rectangle(self::CUT + $tileWidth, self::CUT, self::GLUE, $tileHeight + self::GLUE)->restore();
            $canvas->fillColor([0.33, 0.33, 0.33])->text($this->trans('chart.glue_under', ['%sheet%' => self::LETTERS[$column + 1] . ($row + 1)]), self::CUT + $tileWidth + self::GLUE / 2 - 1, self::CUT + $tileHeight / 2, 3, 90);
        }
        if (!$lastRow) {
            $canvas->save()->fillColor([0.0, 0.0, 0.0], true)->rectangle(self::CUT, self::CUT + $tileHeight, $tileWidth + ($lastColumn ? 0 : self::GLUE), self::GLUE)->restore();
            $canvas->fillColor([0.33, 0.33, 0.33])->text($this->trans('chart.glue_under', ['%sheet%' => self::LETTERS[$column] . ($row + 2)]), self::CUT + $tileWidth / 2, self::CUT + $tileHeight + self::GLUE / 2 + 1, 3);
        }
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
