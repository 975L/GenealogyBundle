<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A vector PDF written by hand, with what a chart needs and nothing more: pages of any size in millimetres, forms drawn once and placed on several pages, Helvetica and a translucent fill
class PdfDocument
{
    private const float POINTS_PER_MM = 72 / 25.4;

    // Fixed objects: catalog, page tree, the two fonts and the translucent graphic state
    private const int FIRST_FREE_OBJECT = 6;

    /** @var array<int, string> */
    private array $objects = [];

    /** @var list<int> */
    private array $pages = [];

    /** @var array<string, int> */
    private array $forms = [];

    // A form drawn once in its own millimetre space (y down), placed later by its name with PdfCanvas::form()
    public function addForm(PdfCanvas $canvas, float $x0, float $y0, float $x1, float $y1): string
    {
        $name = 'Fm' . (\count($this->forms) + 1);
        $content = $canvas->getContent();
        $this->forms[$name] = $this->addObject(\sprintf(
            "<< /Type /XObject /Subtype /Form /BBox [%F %F %F %F] /Resources %s /Length %d >>\nstream\n%s\nendstream",
            $x0,
            $y0,
            $x1,
            $y1,
            $this->resources(false),
            \strlen($content),
            $content
        ));

        return $name;
    }

    // A page in millimetres, the canvas drawn on it in millimetres with y going down from its top left corner, and the areas of the page leading to an address
    /** @param list<array{x: float, y: float, width: float, height: float, url: string}> $links */
    public function addPage(PdfCanvas $canvas, float $width, float $height, array $links = []): void
    {
        $content = \sprintf("%F 0 0 %F 0 %F cm\n", self::POINTS_PER_MM, -self::POINTS_PER_MM, $height * self::POINTS_PER_MM) . $canvas->getContent();
        $contentId = $this->addObject(\sprintf("<< /Length %d >>\nstream\n%s\nendstream", \strlen($content), $content));
        $annotations = array_map(fn (array $link): string => $this->addObject(\sprintf(
            '<< /Type /Annot /Subtype /Link /Rect [%F %F %F %F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>',
            $link['x'] * self::POINTS_PER_MM,
            ($height - $link['y'] - $link['height']) * self::POINTS_PER_MM,
            ($link['x'] + $link['width']) * self::POINTS_PER_MM,
            ($height - $link['y']) * self::POINTS_PER_MM,
            strtr($link['url'], ['\\' => '\\\\', '(' => '\(', ')' => '\)'])
        )) . ' 0 R', $links);
        $this->pages[] = $this->addObject(\sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %F %F] /Resources %s /Contents %d 0 R%s >>',
            $width * self::POINTS_PER_MM,
            $height * self::POINTS_PER_MM,
            $this->resources(true),
            $contentId,
            [] === $annotations ? '' : ' /Annots [' . implode(' ', $annotations) . ']'
        ));
    }

    // The whole file: header, objects, cross-reference table and trailer
    public function output(): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => \sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $this->pages)), \count($this->pages)),
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /ExtGState /ca 0.14 >>',
        ] + $this->objects;
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = \strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = \strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (\count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= \sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . \sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", \count($objects) + 1, $xref);
    }

    // Adds an object to the document, returning its number
    private function addObject(string $body): int
    {
        $id = self::FIRST_FREE_OBJECT + \count($this->objects);
        $this->objects[$id] = $body;

        return $id;
    }

    // Fonts and graphic state everywhere, the forms only on pages since a form never draws another
    private function resources(bool $withForms): string
    {
        $forms = $withForms && [] !== $this->forms
            ? ' /XObject << ' . implode(' ', array_map(static fn (string $name, int $id): string => '/' . $name . ' ' . $id . ' 0 R', array_keys($this->forms), $this->forms)) . ' >>'
            : '';

        return '<< /Font << /F1 3 0 R /F2 4 0 R >> /ExtGState << /GS1 5 0 R >>' . $forms . ' >>';
    }
}
