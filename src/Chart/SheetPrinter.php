<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\UiBundle\Service\PdfFooterLogo;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

// PDF chart with footer and QR code, on one A4 page if it fits, else a poster or overlapping A4 sheets after an assembly plan
class SheetPrinter
{
    // Sheet layout (mm): a margin cut off on top and left, the glue strip right and bottom, the printer's own border
    private const float CUT = 12.0;

    private const float GLUE = 12.0;

    private const float BORDER = 5.0;

    // The band a poster keeps for its footer (mm), the footer's text size (mm, 7 pt) and grey
    private const float FOOTER = 6.0;

    private const float FOOTER_SIZE = 2.5;

    private const array FOOTER_INK = [0.33, 0.33, 0.33];

    // The room left between the chart and the QR code (mm)
    private const float CODE_GAP = 2.0;

    // The reference written under the QR code (mm): its line, and its text, reduced for an id wider than the code
    private const float REFERENCE = 4.5;

    private const float REFERENCE_SIZE = 4.0;

    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    // The smallest text a chart reduced to hold on one A4 page may keep (mm, about 4.5 pt once printed), beyond which it is printed at its real size on several
    public const float MIN_A4_TEXT = 1.6;

    // The tallest logo kept in pixels, about 460 dpi on a footer line, so that a large picture does not weigh on every PDF
    private const int LOGO_HEIGHT = 64;

    // The logo's pixels, a vector one being drawn once for all the PDFs of a run
    private ?\GdImage $logoPixels = null;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PdfFooter $pdfFooter,
        private readonly PersonQrCode $personQrCode,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir = '',
    ) {
    }

    // One A4 page when the chart holds on it, reduced only as much as needed, one page as large as the chart otherwise, the footer naming the file below it
    public function poster(ChartDrawing $drawing, string $name): string
    {
        $bounds = $drawing->bounds;
        $document = new PdfDocument();
        $logo = $this->logo($document);
        $form = $document->addForm($drawing->canvas, ...$bounds);
        $code = $this->code($document, $drawing);
        $band = $this->band($drawing);
        $a4 = $this->a4($drawing);
        if (null === $a4) {
            $border = null === $code ? 1.0 : self::BORDER;
            $height = $drawing->height() + $band + $border - 1;
            $canvas = new PdfCanvas()->save()->transform(1, 0, 0, 1, -$bounds[0], -$bounds[1])->form($form)->restore();
            $this->footer($canvas, $logo, $name, 1, 1, self::drawCode($canvas, $code, $drawing->width(), $height - $border) / 2, $height - $border - 1);
            $document->addPage($canvas, $drawing->width(), $height, self::placed($drawing->canvas->getLinks(), 1, -$bounds[0], -$bounds[1]));

            return $document->output();
        }

        // Centred above the footer band at the scale found
        $left = ($a4['width'] - $drawing->width() * $a4['scale']) / 2;
        $top = ($a4['height'] - $band - $drawing->height() * $a4['scale']) / 2;
        $canvas = new PdfCanvas()->save()->transform($a4['scale'], 0, 0, $a4['scale'], $left - $bounds[0] * $a4['scale'], $top - $bounds[1] * $a4['scale'])->form($form)->restore();
        $this->footer($canvas, $logo, $name, 1, 1, self::drawCode($canvas, $code, $a4['width'], $a4['height'] - self::BORDER) / 2, $a4['height'] - self::BORDER - 1.5);
        $document->addPage($canvas, $a4['width'], $a4['height'], self::placed($drawing->canvas->getLinks(), $a4['scale'], $left - $bounds[0] * $a4['scale'], $top - $bounds[1] * $a4['scale']));

        return $document->output();
    }

    // Whether the chart needs several A4 sheets, holding on one page otherwise
    public function needsSheets(ChartDrawing $drawing): bool
    {
        return null === $this->a4($drawing);
    }

    // The assembly plan, then every sheet of the grid, row by row, or only those named; the one A4 page of the poster for a chart holding on it, unless a grid is imposed
    /** @param list<string>|null $only */
    public function sheets(ChartDrawing $drawing, string $name, ?SheetGrid $grid = null, ?array $only = null): string
    {
        if (null === $grid && !$this->needsSheets($drawing)) {
            return $this->poster($drawing, $name);
        }

        $document = new PdfDocument();
        $logo = $this->logo($document);
        $form = $document->addForm($drawing->canvas, ...$drawing->bounds);
        $code = $this->code($document, $drawing);
        $grid ??= self::grid($drawing);
        $this->planPage($document, $logo, $code, $form, $grid, $name, $only);
        $places = self::places($grid, $only);
        foreach ($places as $index => $place) {
            $this->sheetPage($document, $logo, $grid->isLast(...$place) ? $code : null, $form, $drawing, $grid, $place, [$index + 2, \count($places) + 1], $name);
        }

        return $document->output();
    }

    // The name of a column of sheets: A to Z, then AA, AB... as a spreadsheet names its own
    public static function column(int $index): string
    {
        $name = '';
        for (++$index; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = self::LETTERS[($index - 1) % 26] . $name;
        }

        return $name;
    }

    // The links of a drawing on a page where it is scaled then moved, those of a sheet cut to the part of the drawing it shows
    /**
     * @param list<array{x: float, y: float, width: float, height: float, url: string}> $links
     * @param array{float, float, float, float}|null                                    $window
     *
     * @return list<array{x: float, y: float, width: float, height: float, url: string}>
     */
    private static function placed(array $links, float $scale, float $dx, float $dy, ?array $window = null): array
    {
        $placed = [];
        foreach ($links as $link) {
            $x0 = $link['x'] * $scale + $dx;
            $y0 = $link['y'] * $scale + $dy;
            $x1 = $x0 + $link['width'] * $scale;
            $y1 = $y0 + $link['height'] * $scale;
            if (null !== $window) {
                [$x0, $y0, $x1, $y1] = [max($x0, $window[0]), max($y0, $window[1]), min($x1, $window[2]), min($y1, $window[3])];
            }
            if ($x1 > $x0 && $y1 > $y0) {
                $placed[] = ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0, 'height' => $y1 - $y0, 'url' => $link['url']];
            }
        }

        return $placed;
    }

    // A4 orientation holding the chart at real or reduced size keeping MIN_A4_TEXT, larger scale winning, null if neither
    /** @return array{width: float, height: float, scale: float}|null */
    private function a4(ChartDrawing $drawing): ?array
    {
        $best = null;
        foreach ([[210.0, 297.0], [297.0, 210.0]] as [$pageWidth, $pageHeight]) {
            $scale = min(1.0, ($pageWidth - 2 * self::BORDER) / $drawing->width(), ($pageHeight - 2 * self::BORDER - $this->band($drawing)) / $drawing->height());
            if ($drawing->smallest * $scale >= self::MIN_A4_TEXT && (null === $best || $scale > $best['scale'])) {
                $best = ['width' => $pageWidth, 'height' => $pageHeight, 'scale' => $scale];
            }
        }

        return $best;
    }

    // A4 portrait or landscape, whichever needs fewer sheets, and how many of them across and down
    public static function grid(ChartDrawing $drawing): SheetGrid
    {
        [$width, $height] = [$drawing->width(), $drawing->height()];
        $best = null;
        foreach ([[210.0, 297.0], [297.0, 210.0]] as [$pageWidth, $pageHeight]) {
            $tileWidth = $pageWidth - self::CUT - self::GLUE - self::BORDER;
            $tileHeight = $pageHeight - self::CUT - self::GLUE - self::BORDER;
            $columns = (int) ceil($width / $tileWidth);
            $rows = (int) ceil($height / $tileHeight);

            // The chart centred on the grid, its blank shared on every side
            $grid = new SheetGrid($pageWidth, $pageHeight, $tileWidth, $tileHeight, $drawing->bounds[0] - ($columns * $tileWidth - $width) / 2, $drawing->bounds[1] - ($rows * $tileHeight - $height) / 2, range(0, $columns - 1), range(0, $rows - 1));
            if (null === $best || $grid->count() < $best->count()) {
                $best = $grid;
            }
        }

        return $best;
    }

    // The whole chart in miniature on an A4 portrait page, the grid of sheets over it and how to put them together
    /**
     * @param array{name: string, ratio: float}|null                                                $logo
     * @param array{name: string, url: string, reference: string, width: float, height: float}|null $code
     * @param list<string>|null                                                                     $only the sheets printed, shown in red among the others, all of them when null
     */
    private function planPage(PdfDocument $document, ?array $logo, ?array $code, string $form, SheetGrid $grid, string $name, ?array $only): void
    {
        $gridWidth = \count($grid->columns) * $grid->tileWidth;
        $gridHeight = \count($grid->rows) * $grid->tileHeight;
        $scale = min(190 / $gridWidth, (null === $code ? 240 : 240 - $code['height'] - self::referenceLine($code['reference'])) / $gridHeight);
        $left = (210 - $gridWidth * $scale) / 2;
        $top = 44.0;
        $canvas = new PdfCanvas();
        [$title, $help] = null === $only
            ? ['chart.plan_title', ['chart.plan_help_1', 'chart.plan_help_2', 'chart.plan_help_3']]
            : ['chart.changes_title', ['chart.changes_help_1', 'chart.changes_help_2', 'chart.changes_help_3']];
        $canvas->fillColor([0.0, 0.0, 0.0])->text($this->trans($title, ['%columns%' => \count($grid->columns), '%rows%' => \count($grid->rows), '%count%' => \count($only ?? [])]), 105, 16, 7, 0, true);
        foreach ($help as $index => $key) {
            $canvas->text($this->trans($key), 105, 25 + $index * 5, 3.4);
        }
        $canvas->save()->transform($scale, 0, 0, $scale, $left - $grid->left * $scale, $top - $grid->top * $scale)->form($form)->restore();

        // The sheets left as they are first, their frame never over the one of a sheet to print
        $places = self::places($grid, $only);
        $this->planSheets($canvas, $grid, array_udiff(self::places($grid), $places, static fn (array $a, array $b): int => $a <=> $b), [$left, $top, $scale], [0.5, 0.5, 0.5]);
        if (null !== $only) {
            $canvas->save()->fillColor([0.8, 0.0, 0.0], true);
            foreach ($places as [$column, $row]) {
                $canvas->rectangle($left + $column * $grid->tileWidth * $scale, $top + $row * $grid->tileHeight * $scale, $grid->tileWidth * $scale, $grid->tileHeight * $scale);
            }
            $canvas->restore();
        }
        $this->planSheets($canvas, $grid, $places, [$left, $top, $scale], [0.8, 0.0, 0.0]);
        $this->footer($canvas, $logo, $name, 1, 1 + \count($places), self::drawCode($canvas, $code, 210, 297 - self::BORDER) / 2, 292);
        $document->addPage($canvas, 210, 297);
    }

    // The frames and names of sheets on the plan, in the ink given
    /**
     * @param array<int, array{int, int}> $places
     * @param array{float, float, float}  $frame  the left and top of the plan, and its scale
     * @param array{float, float, float}  $ink
     */
    private function planSheets(PdfCanvas $canvas, SheetGrid $grid, array $places, array $frame, array $ink): void
    {
        [$left, $top, $scale] = $frame;

        // The names of the sheets shrink with them, a plan of a hundred sheets still naming each
        $label = min(4.0, $grid->tileWidth * $scale / 4, $grid->tileHeight * $scale / 2);
        $canvas->strokeColor($ink, 0.3)->fillColor($ink);
        foreach ($places as [$column, $row]) {
            $x = $left + $column * $grid->tileWidth * $scale;
            $y = $top + $row * $grid->tileHeight * $scale;
            $canvas->rectangle($x, $y, $grid->tileWidth * $scale, $grid->tileHeight * $scale, 'S');
            $canvas->text($grid->name($column, $row), $x + $label / 2, $y + $label * 1.25, $label, 0, true, 'start');
        }
    }

    // The column and row of each sheet of a grid, row by row, only those of the names given when there are some
    /**
     * @param list<string>|null $only
     *
     * @return list<array{int, int}>
     */
    private static function places(SheetGrid $grid, ?array $only = null): array
    {
        $places = [];
        foreach (array_keys($grid->rows) as $row) {
            foreach (array_keys($grid->columns) as $column) {
                if (null === $only || \in_array($grid->name($column, $row), $only, true)) {
                    $places[] = [$column, $row];
                }
            }
        }

        return $places;
    }

    // One sheet: its share of the chart with the glue strips beyond it, the cut lines on top and left, and where it goes
    /**
     * @param array{name: string, ratio: float}|null                                                $logo
     * @param array{name: string, url: string, reference: string, width: float, height: float}|null $code
     * @param array{int, int}                                                                       $place its column and row, from 0
     * @param array{int, int}                                                                       $pages its page and how many the file holds
     */
    private function sheetPage(PdfDocument $document, ?array $logo, ?array $code, string $form, ChartDrawing $drawing, SheetGrid $grid, array $place, array $pages, string $name): void
    {
        [$column, $row] = $place;
        $tileWidth = $grid->tileWidth;
        $tileHeight = $grid->tileHeight;
        $dx = self::CUT - $column * $tileWidth - $grid->left;
        $dy = self::CUT - $row * $tileHeight - $grid->top;
        $canvas = new PdfCanvas();
        $canvas->save()->clip(self::CUT, self::CUT, $tileWidth + self::GLUE, $tileHeight + self::GLUE)
            ->transform(1, 0, 0, 1, $dx, $dy)
            ->form($form)->restore();
        $this->glueStrips($canvas, $grid, $column, $row);

        // Cut lines only where the sheet covers another one
        $canvas->strokeColor([0.0, 0.0, 0.0], 0.3);
        if ($row > 0) {
            $canvas->line(0, self::CUT, $grid->pageWidth, self::CUT);
        }
        if ($column > 0) {
            $canvas->line(self::CUT, 0, self::CUT, $grid->pageHeight);
        }
        $key = match (true) {
            $row > 0 && $column > 0 => 'chart.sheet_cut_both',
            $row > 0 => 'chart.sheet_cut_top',
            $column > 0 => 'chart.sheet_cut_left',
            default => 'chart.sheet_cut_none',
        };
        $sheet = $grid->name($column, $row);
        $canvas->fillColor([0.0, 0.0, 0.0])->text($sheet, self::CUT + 2, self::CUT - 4, 5, 0, true, 'start');
        $canvas->text($this->trans($key) . ' · ' . $this->trans('chart.sheet_position', [
            '%row%' => $grid->rows[$row] + 1,
            '%column%' => self::column($grid->columns[$column]),
            '%number%' => $row * \count($grid->columns) + $column + 1,
            '%total%' => $grid->count(),
        ]), self::CUT + 4 + PdfCanvas::textWidth($sheet, 5, true), self::CUT - 4, 3, 0, false, 'start');

        // On the last sheet alone, in the corner nothing is glued over
        self::drawCode($canvas, $code, $grid->pageWidth, $grid->pageHeight - self::BORDER);

        // The footer reads upwards in the left margin, the only one neither glued over nor holding the sheet's position
        $this->footer($canvas, $logo, $name, $pages[0], $pages[1], self::CUT / 2 + 1.25, $grid->pageHeight / 2, -90);
        $document->addPage($canvas, $grid->pageWidth, $grid->pageHeight, self::placed($drawing->canvas->getLinks(), 1, $dx, $dy, [self::CUT, self::CUT, self::CUT + $tileWidth + self::GLUE, self::CUT + $tileHeight + self::GLUE]));
    }

    // Greyed strips right and bottom, where the next sheets come over, each naming the sheet laid on it
    private function glueStrips(PdfCanvas $canvas, SheetGrid $grid, int $column, int $row): void
    {
        $lastColumn = \count($grid->columns) - 1 === $column;
        if (!$lastColumn) {
            $canvas->save()->fillColor([0.0, 0.0, 0.0], true)->rectangle(self::CUT + $grid->tileWidth, self::CUT, self::GLUE, $grid->tileHeight + self::GLUE)->restore();
            $canvas->fillColor([0.33, 0.33, 0.33])->text($this->trans('chart.glue_under', ['%sheet%' => $grid->name($column + 1, $row)]), self::CUT + $grid->tileWidth + self::GLUE / 2 - 1, self::CUT + $grid->tileHeight / 2, 3, 90);
        }
        if (\count($grid->rows) - 1 !== $row) {
            $canvas->save()->fillColor([0.0, 0.0, 0.0], true)->rectangle(self::CUT, self::CUT + $grid->tileHeight, $grid->tileWidth + ($lastColumn ? 0 : self::GLUE), self::GLUE)->restore();
            $canvas->fillColor([0.33, 0.33, 0.33])->text($this->trans('chart.glue_under', ['%sheet%' => $grid->name($column, $row + 1)]), self::CUT + $grid->tileWidth / 2, self::CUT + $grid->tileHeight + self::GLUE / 2 + 1, 3);
        }
    }

    // The band kept below a drawing, taller when a QR code stands in it
    private function band(ChartDrawing $drawing): float
    {
        return '' === $drawing->url ? self::FOOTER : $this->personQrCode->size($drawing->url)['height'] + self::CODE_GAP + self::referenceLine($drawing->reference);
    }

    // The height kept under the QR code for its reference, none without one
    private static function referenceLine(string $reference): float
    {
        return '' === $reference ? 0.0 : self::REFERENCE;
    }

    // The QR code leading to the address of the drawing, held by the document, null when the drawing has none
    /** @return array{name: string, url: string, reference: string, width: float, height: float}|null */
    private function code(PdfDocument $document, ChartDrawing $drawing): ?array
    {
        return '' === $drawing->url ? null : ['name' => $document->addImage($this->personQrCode->pixels($drawing->url)), 'url' => $drawing->url, 'reference' => $drawing->reference, ...$this->personQrCode->size($drawing->url)];
    }

    // Draws the QR code at the right end of a page of this width, its reference centred under it, the foot of both at the height given, leading to its address when clicked too; the width left to the footer
    /** @param array{name: string, url: string, reference: string, width: float, height: float}|null $code */
    private static function drawCode(PdfCanvas $canvas, ?array $code, float $width, float $foot): float
    {
        if (null === $code) {
            return $width;
        }
        $left = $width - self::BORDER - $code['width'];
        $top = $foot - $code['height'] - self::referenceLine($code['reference']);
        $canvas->image($code['name'], $left, $top, $code['width'], $code['height'])->link($left, $top, $code['width'], $code['height'], $code['url']);
        if ('' !== $code['reference']) {
            $size = self::REFERENCE_SIZE * min(1.0, $code['width'] / PdfCanvas::textWidth($code['reference'], self::REFERENCE_SIZE, true));
            $canvas->fillColor([0.0, 0.0, 0.0])->text($code['reference'], $left + $code['width'] / 2, $foot, $size, 0, true);
        }

        return $left;
    }

    // The site's logo held by the document for its footers, null when the site has none this server can read
    /** @return array{name: string, ratio: float}|null */
    private function logo(PdfDocument $document): ?array
    {
        $logo = PdfFooterLogo::find($this->projectDir);
        $this->logoPixels ??= self::scaled($logo?->pixels());

        return null === $logo || null === $this->logoPixels ? null : ['name' => $document->addImage($this->logoPixels), 'ratio' => $logo->ratio];
    }

    // The logo's pixels brought down to LOGO_HEIGHT when taller
    private static function scaled(?\GdImage $pixels): ?\GdImage
    {
        if (null === $pixels || imagesy($pixels) <= self::LOGO_HEIGHT) {
            return $pixels;
        }

        return imagescale($pixels, max(1, (int) round(imagesx($pixels) * self::LOGO_HEIGHT / imagesy($pixels))), self::LOGO_HEIGHT) ?: $pixels;
    }

    // The footer line, small and grey, centred on the point given, the logo standing before the name of the site, both leading to it
    /** @param array{name: string, ratio: float}|null $logo */
    private function footer(PdfCanvas $canvas, ?array $logo, string $name, int $page, int $pages, float $x, float $y, float $degrees = 0.0): void
    {
        $text = $this->pdfFooter->text($name, $page, $pages);
        [$before, $after] = PdfFooterLogo::split($text) ?? [$text, ''];
        $after = null === $logo ? ltrim($after) : $after;
        $height = self::FOOTER_SIZE * PdfFooterLogo::HEIGHT;
        $width = $height * ($logo['ratio'] ?? 0);
        $beforeWidth = PdfCanvas::textWidth($before, self::FOOTER_SIZE);
        $signatureWidth = $width + PdfCanvas::textWidth($after, self::FOOTER_SIZE);
        $left = -($beforeWidth + $signatureWidth) / 2;
        [$cos, $sin] = [cos(deg2rad($degrees)), sin(deg2rad($degrees))];
        $url = $this->pdfFooter->url();
        if ('' !== $url && '' !== $after) {
            $middle = $left + $beforeWidth + $signatureWidth / 2;
            $canvas->turnedLink($x + $cos * $middle, $y + $sin * $middle, $signatureWidth, self::FOOTER_SIZE, $degrees, $url);
        }

        $canvas->fillColor(self::FOOTER_INK);
        if (null === $logo || '' === $after) {
            $canvas->text($before . $after, $x, $y, self::FOOTER_SIZE, $degrees);

            return;
        }

        // Drawn flat from the middle of the line, the whole of it being turned
        $canvas->save()->transform($cos, $sin, -$sin, $cos, $x, $y)
            ->text($before, $left, 0, self::FOOTER_SIZE, 0, false, 'start')
            ->image($logo['name'], $left + $beforeWidth, -$height / 2 - self::FOOTER_SIZE * 0.36, $width, $height)
            ->text($after, $left + $beforeWidth + $width, 0, self::FOOTER_SIZE, 0, false, 'start')
            ->restore();
    }

    // A text of the bundle's domain
    /** @param array<string, int|string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
