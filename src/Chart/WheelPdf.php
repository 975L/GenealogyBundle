<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The ancestor wheel of a person drawn as a PDF to print, by SheetPrinter: on one A4 page when it holds on it, otherwise as one poster or as A4 sheets to put together
class WheelPdf
{
    // Room around the wheel, above it for the title and below it for the legend
    private const float PADDING = 12.0;

    private const float TITLE = 26.0;

    private const float LEGEND = 36.0;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SheetPrinter $sheetPrinter,
        private readonly EventActs $eventActs,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // One A4 page when the wheel holds on it, reduced only as much as needed, one page as large as the wheel otherwise
    public function poster(Person $person): string
    {
        return $this->sheetPrinter->poster($this->wheel($person));
    }

    // Whether the wheel needs several A4 sheets, holding on one page otherwise
    public function needsSheets(Person $person): bool
    {
        return $this->sheetPrinter->needsSheets($this->wheel($person));
    }

    // The assembly plan, then every sheet of the grid; the one A4 page of the poster for a wheel holding on it
    public function sheets(Person $person): string
    {
        return $this->sheetPrinter->sheets($this->wheel($person));
    }

    // The wheel drawn around its centre, its title and legend, in the box holding them all
    private function wheel(Person $person): ChartDrawing
    {
        $tree = AncestorTree::of($person);
        $layout = WheelLayout::of($tree, $this->trans(...), fn (Person | Family $record, string $date): ?string => $this->eventActs->url($record, $date, true));
        $canvas = new PdfCanvas();
        $smallest = PHP_FLOAT_MAX;
        foreach ($layout->cells as $cell) {
            $canvas->fillColor($cell->rgb)->strokeColor([0.4, 0.4, 0.4], 0.15)->sector(0, 0, $cell->innerRadius, $cell->outerRadius, $cell->fromAngle, $cell->toAngle);
            foreach ($cell->texts as $text) {
                $smallest = min($smallest, $text->size);
                $canvas->fillColor([0.0, 0.0, 0.0])->text($text->text, $text->x, $text->y, $text->size, $text->degrees, $text->bold);
            }
            // The ticks of its dates leading to their records
            foreach ($cell->ticks as $tick) {
                $angle = deg2rad($tick->degrees);
                $canvas->tick($tick->x - cos($angle) * $tick->size / 2, $tick->y - sin($angle) * $tick->size / 2, $tick->size, TreeLayout::TICK_COLOR, $tick->degrees)->turnedLink($tick->x, $tick->y, $tick->size, $tick->size, $tick->degrees, $tick->url);
            }
            // The first line, the name, leading to the person's sheet
            $name = $cell->texts[0] ?? null;
            if (null !== $name) {
                $canvas->turnedLink($name->x, $name->y, PdfCanvas::textWidth($name->text, $name->size, $name->bold), $name->size, $name->degrees, $this->urlGenerator->generate('genealogy_person', ['xref' => $tree->people[$cell->number]->getXref()], UrlGeneratorInterface::ABSOLUTE_URL));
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

        return new ChartDrawing($canvas, $bounds, $smallest);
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
            $canvas->fillColor([0.0, 0.0, 0.0])->text($this->trans('chart.legend', ['%name%' => $person->getFullName(), '%xref%' => $person->getXref()]), $x + 13, $y + $index * 8 + 4.8, 4.5, 0, false, 'start');
        }
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
