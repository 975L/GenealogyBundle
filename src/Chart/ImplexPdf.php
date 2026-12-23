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
use c975L\GenealogyBundle\Twig\LineageExtension;
use Symfony\Contracts\Translation\TranslatorInterface;

// A union of spouses related by blood printed as a PDF by SheetPrinter: its title and tie above the drawing (ImplexLayout), the records proving it link by link below, each ticked and leading to its scan, its QR code to the sheet of the first spouse
class ImplexPdf
{
    // Room around the drawing, between its parts, and the text sizes of the title, of the tie and of the records
    private const float PADDING = 12.0;

    private const float GAP = 8.0;

    private const float TITLE_SIZE = 5.0;

    private const float LEAD_SIZE = 3.2;

    private const float PROOF_SIZE = 2.6;

    // Colours of a record still to find and of the texts
    private const array MISSING = [0.65, 0.45, 0.11];

    private const array INK = [0.0, 0.0, 0.0];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SheetPrinter $sheetPrinter,
        private readonly ImplexDrawing $implexDrawing,
        private readonly DocumentName $documentName,
        private readonly PersonUrlProviderInterface $personUrlProvider,
        private readonly ?DocumentUrlProviderInterface $documentUrlProvider = null,
        private readonly ?PrintStyleInterface $printStyle = null,
    ) {
    }

    // One A4 page holding the whole drawing, reduced as much as needed
    /** @param array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship */
    public function poster(Family $family, array $kinship): string
    {
        $layout = $this->implexDrawing->layout($family, $kinship);
        $canvas = new PdfCanvas($this->printStyle);
        self::draw($canvas, $layout);
        [$left, $top, $right, $bottom] = $layout->bounds;
        $axis = ($left + $right) / 2;

        // The title, the tie in a sentence, then its figures, centred above the drawing
        $lines = [[$family->getHusband()?->getFullName() . ' × ' . $family->getWife()?->getFullName(), self::TITLE_SIZE, true], [$this->sentence($kinship), self::LEAD_SIZE, false]];
        if ($kinship['half'] && 'half_sibling' !== $kinship['relation']) {
            $lines[] = [$this->trans('chart.kinship_half'), self::LEAD_SIZE, false];
        }
        $lines[] = [$this->trans('chart.kinship_degree', ['%degree%' => (int) $kinship['degree']]), ImplexLayout::DETAIL_SIZE, false];
        $y = $top - self::GAP - array_sum(array_map(static fn (array $line): float => $line[1] * 1.6, $lines));
        $head = $y;
        $widest = $right - $left;
        foreach ($lines as [$text, $size, $bold]) {
            $y += $size * 1.6;
            $canvas->fillColor(self::INK)->text($text, $axis, $y, $size, 0, $bold);
            $widest = max($widest, PdfCanvas::textWidth($text, $size, $bold));
        }

        [$bottom, $end] = $this->proofs($canvas, $this->implexDrawing->proofs($family, $kinship), $axis - $widest / 2, $bottom + self::GAP);

        $person = $kinship['person'];
        $url = $this->documentUrlProvider?->union($family, $person) ?? $this->personUrlProvider->url($person);

        return $this->sheetPrinter->poster(new ChartDrawing($canvas, [$axis - $widest / 2 - self::PADDING, $head - self::PADDING, max($axis + $widest / 2, $end) + self::PADDING, $bottom + self::PADDING], ImplexLayout::DETAIL_SIZE, $url, $person->getReference()), $this->documentName->union($family));
    }

    // The boxes, lines and texts of a layout, each box leading to its person's sheet and each tick to its record
    private static function draw(PdfCanvas $canvas, ImplexLayout $layout): void
    {
        foreach ($layout->strokes as $stroke) {
            $canvas->strokeColor($stroke['rgb'], $stroke['width'])->line($stroke['x0'], $stroke['y0'], $stroke['x1'], $stroke['y1']);
        }
        foreach ($layout->boxes as $box) {
            $canvas->fillColor($box['rgb'])->strokeColor($box['border'], $box['width'])->rectangle($box['x'], $box['y'], ImplexLayout::BOX_WIDTH, ImplexLayout::BOX_HEIGHT, 'B');
            $canvas->link($box['x'], $box['y'], ImplexLayout::BOX_WIDTH, ImplexLayout::BOX_HEIGHT / 2, $box['url']);
        }
        foreach ($layout->texts as $text) {
            TreePdf::line($canvas, $text['line'], $text['x'], $text['y'], $text['rgb']);
        }
    }

    // The records proving the union, one a line under its title, a tick leading to the scan of each record found; the bottom of the list and the right end of its longest line
    /**
     * @param list<array{text: string, date: ?string, url: ?string}> $proofs
     *
     * @return array{float, float}
     */
    private function proofs(PdfCanvas $canvas, array $proofs, float $x, float $y): array
    {
        $y += self::LEAD_SIZE;
        $title = $this->trans('chart.implex_proofs');
        $canvas->fillColor(self::INK)->text($title, $x, $y, self::LEAD_SIZE, 0, true, 'start');
        $end = $x + PdfCanvas::textWidth($title, self::LEAD_SIZE, true);
        foreach ($proofs as $proof) {
            $y += self::PROOF_SIZE * 1.6;
            $text = $proof['text'] . (null !== $proof['date'] ? ', ' . $proof['date'] : '') . (null === $proof['url'] ? ' — ' . $this->trans('chart.implex_no_record') : '');
            $end = max($end, $x + self::PROOF_SIZE + PdfCanvas::textWidth($text, self::PROOF_SIZE, false));
            if (null === $proof['url']) {
                $canvas->fillColor(self::MISSING)->text($text, $x + self::PROOF_SIZE, $y, self::PROOF_SIZE, 0, false, 'start');
                continue;
            }
            TreePdf::line($canvas, TreeLayout::line([['act' => $proof['url']], ['text' => $text]], self::PROOF_SIZE), $x, $y, self::INK);
        }

        return [$y, $end];
    }

    // "The husband is the <relation> of the wife."
    /** @param array{person: Person, other: Person, relation: string, parameters: array<string, int>} $kinship */
    private function sentence(array $kinship): string
    {
        return $this->trans('chart.kinship_sentence', [
            '%person%' => $kinship['person']->getFullName(),
            '%other%' => $kinship['other']->getFullName(),
            '%relation%' => $this->trans(LineageExtension::key($kinship['relation'], $kinship['person']), $kinship['parameters']),
        ]);
    }

    // A text of the bundle's domain
    /** @param array<string, int|string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy');
    }
}
