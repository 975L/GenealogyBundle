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
use c975L\GenealogyBundle\Link\DocumentUrlProviderInterface;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Service\EventActs;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The ancestor wheel of a person drawn as a PDF to print, by SheetPrinter: on one A4 page when it holds on it, otherwise as one poster or as A4 sheets to put together
class WheelPdf
{
    // Room around the wheel, above it for the title and below it for the legend
    private const float PADDING = 12.0;

    private const float TITLE = 26.0;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SheetPrinter $sheetPrinter,
        private readonly EventActs $eventActs,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly DocumentName $documentName,
        private readonly PersonUrlProviderInterface $personUrlProvider,
        private readonly ?DocumentUrlProviderInterface $documentUrlProvider = null,
        private readonly ?PrintStyleInterface $printStyle = null,
    ) {
    }

    // One A4 page when the wheel holds on it, reduced only as much as needed, one page as large as the wheel otherwise
    public function poster(Person $person): string
    {
        return $this->sheetPrinter->poster($this->wheel(ChartStore::WHEEL, $person)[0], $this->documentName->of(ChartStore::WHEEL, $person));
    }

    // Whether the wheel needs several A4 sheets, holding on one page otherwise
    public function needsSheets(Person $person): bool
    {
        return $this->sheetPrinter->needsSheets($this->wheel(ChartStore::WHEEL, $person)[0]);
    }

    // The assembly plan, then every sheet of the grid, fitting those of a former print when there is one; the one A4 page of the poster for a wheel holding on it
    public function sheets(Person $person, ?WheelPrint $former = null): string
    {
        [$drawing, $print] = $this->wheel(ChartStore::WHEEL_SHEETS, $person, $former);

        return $this->sheetPrinter->sheets($drawing, $this->documentName->of(ChartStore::WHEEL_SHEETS, $person), null === $former ? null : $print->grid);
    }

    // What sheets() prints, for an application to keep and give back as the former print; null for a wheel holding on one A4 page
    public function print(Person $person, ?WheelPrint $former = null): ?WheelPrint
    {
        [$drawing, $print] = $this->wheel(ChartStore::WHEEL_SHEETS, $person, $former);

        return null === $former && !$this->sheetPrinter->needsSheets($drawing) ? null : $print;
    }

    // The assembly plan, then only the sheets to print again to bring a former print up to date; null when none has changed
    public function changes(Person $person, WheelPrint $former): ?string
    {
        [$drawing, $print] = $this->wheel(ChartStore::WHEEL_SHEETS, $person, $former);
        $changed = $print->changedSince($former);

        return [] === $changed ? null : $this->sheetPrinter->sheets($drawing, $this->documentName->of(ChartStore::WHEEL_SHEETS, $person), $print->grid, $changed);
    }

    // The wheel around its centre, its title and legend, in the box holding them all, its code leading to the document of the kind given, and what its sheets hold
    /** @return array{ChartDrawing, WheelPrint} */
    private function wheel(string $kind, Person $person, ?WheelPrint $former = null): array
    {
        $tree = AncestorTree::of($person);
        $layout = WheelLayout::of($tree, $this->trans(...), fn (Person | Family $record, string $date): ?string => $this->eventActs->url($record, $date, true), $former->spans ?? []);
        $canvas = new PdfCanvas($this->printStyle);
        $smallest = $this->drawSectors($canvas, $tree, $layout);

        // The title over the box, widened when it is wider than the wheel, a small one having only a generation or two
        $title = $this->trans('chart.title', ['%name%' => $person->getFullName()]);
        $box = self::box($layout, PdfCanvas::textWidth($title, 12, true) / 2 + self::PADDING, $former);
        $title = new WheelText($title, 0, $box[1] + 18, 12, 0, true);
        $canvas->fillColor([0.0, 0.0, 0.0])->text($title->text, $title->x, $title->y, $title->size, 0, true);
        $legend = [$box[0] + 12, $box[3] - BranchPalette::LEGEND_HEIGHT, $box[2] - $box[0] - 24];
        $right = $this->legend($canvas, $tree, ...$legend);
        $bounds = [$box[0], $box[1], max($box[2], $right + self::PADDING), $box[3]];
        $drawing = new ChartDrawing($canvas, $bounds, $smallest, $this->documentUrlProvider?->of($kind, $person) ?? $this->personUrlProvider->url($person), $person->getReference());

        // The legend told from its drawing in the colours of the bundle, a style chosen since changing no sheet
        $marks = SheetMarks::of($layout);
        $marks->text($title);
        $plain = new PdfCanvas();
        $this->legend($plain, $tree, ...$legend);
        if ('' !== $plain->getContent()) {
            $letters = EmbeddedFont::isNeededBy($plain->getTexts()) ? $plain->getTexts() : '';
            $marks->box($plain->getContent() . $letters, $legend[0], $legend[1], $right, $box[3]);
        }
        $grid = ($former->grid ?? SheetPrinter::grid($drawing))->covering($bounds);

        return [$drawing, new WheelPrint($layout->spans, $box, $grid, $marks->sheets($grid))];
    }

    // The box of the wheel, its title and the height of its legend, never smaller than the one of a former print, whose title and legend keep their places
    /** @return array{float, float, float, float} */
    private static function box(WheelLayout $layout, float $half, ?WheelPrint $former): array
    {
        [$left, $top, $right, $bottom] = $layout->extent;
        $box = [min($left - self::PADDING, -$half), $top - self::PADDING - self::TITLE, max($right + self::PADDING, $half), $bottom + self::PADDING + BranchPalette::LEGEND_HEIGHT];

        return null === $former ? $box : [min($box[0], $former->box[0]), min($box[1], $former->box[1]), max($box[2], $former->box[2]), max($box[3], $former->box[3])];
    }

    // The sectors, their texts, ticks and links, then the borders of the branches, returning the smallest text drawn
    private function drawSectors(PdfCanvas $canvas, AncestorTree $tree, WheelLayout $layout): float
    {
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
                $canvas->turnedLink($name->x, $name->y, PdfCanvas::textWidth($name->text, $name->size, $name->bold), $name->size, $name->degrees, $this->urlGenerator->generate('genealogy_person', ['uid' => $tree->people[$cell->number]->getUid()], UrlGeneratorInterface::ABSOLUTE_URL));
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

        return $smallest;
    }

    // One line per great-grandparent's branch with its hue, returning where the legend ends on the right
    private function legend(PdfCanvas $canvas, AncestorTree $tree, float $x, float $y, float $width): float
    {
        $lines = [];
        foreach (array_keys(BranchPalette::HUES) as $index => $number) {
            if ($tree->has($number)) {
                $person = $tree->people[$number];
                $lines[$index] = [BranchPalette::ancestor($number, $person->getSex()), $this->trans('chart.legend', ['%name%' => $person->getFullName(), '%xref%' => $person->getReference()])];
            }
        }

        return BranchPalette::legend($canvas, $lines, $x, $y, $width);
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
