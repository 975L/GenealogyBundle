<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A vector PDF written by hand, with what a chart needs and nothing more: pages of any size in millimetres, forms and images held once and placed on several pages, Helvetica and a translucent fill
class PdfDocument
{
    private const float POINTS_PER_MM = 72 / 25.4;

    // The largest side of a page readers accept in points, a larger page counting its points this many times larger (UserUnit)
    private const float MAX_POINTS = 14400.0;

    // Fixed objects: catalog, page tree, the two fonts and the translucent graphic state
    private const int FIRST_FREE_OBJECT = 6;

    /** @var array<int, string> */
    private array $objects = [];

    /** @var list<int> */
    private array $pages = [];

    /** @var array<string, int> */
    private array $forms = [];

    /** @var array<string, int> */
    private array $images = [];

    // A form drawn once in its own millimetre space (y down), placed later by its name with PdfCanvas::form()
    public function addForm(PdfCanvas $canvas, float $x0, float $y0, float $x1, float $y1): string
    {
        $name = 'Fm' . (\count($this->forms) + 1);
        $this->forms[$name] = $this->addObject($this->stream(
            \sprintf('/Type /XObject /Subtype /Form /BBox [%F %F %F %F] /Resources %s ', $x0, $y0, $x1, $y1, $this->resources(false)),
            $canvas->getContent()
        ));

        return $name;
    }

    // An image flattened on the white of the paper, placed later by its name with PdfCanvas::image()
    public function addImage(\GdImage $image): string
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $flat = imagecreatetruecolor($width, $height);
        imagefill($flat, 0, 0, 0xFFFFFF);
        imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
        $pixels = '';
        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                $pixels .= substr(pack('N', imagecolorat($flat, $x, $y)), 1);
            }
        }

        $name = 'Im' . (\count($this->images) + 1);
        $this->images[$name] = $this->addObject($this->stream(\sprintf('/Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 ', $width, $height), $pixels));

        return $name;
    }

    // A page in millimetres, the canvas drawn on it in millimetres with y going down from its top left corner, and the areas of the page leading to an address, those of the canvas added to the ones given
    /** @param list<array{x: float, y: float, width: float, height: float, url: string}> $links */
    public function addPage(PdfCanvas $canvas, float $width, float $height, array $links = []): void
    {
        $unit = max(1, (int) ceil(max($width, $height) * self::POINTS_PER_MM / self::MAX_POINTS));
        $scale = self::POINTS_PER_MM / $unit;
        $content = \sprintf("%F 0 0 %F 0 %F cm\n", $scale, -$scale, $height * $scale) . $canvas->getContent();
        $contentId = $this->addObject($this->stream('', $content));
        $annotations = array_map(fn (array $link): string => $this->addObject(\sprintf(
            '<< /Type /Annot /Subtype /Link /Rect [%F %F %F %F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>',
            $link['x'] * $scale,
            ($height - $link['y'] - $link['height']) * $scale,
            ($link['x'] + $link['width']) * $scale,
            ($height - $link['y']) * $scale,
            strtr($link['url'], ['\\' => '\\\\', '(' => '\(', ')' => '\)'])
        )) . ' 0 R', [...$links, ...$canvas->getLinks()]);
        $this->pages[] = $this->addObject(\sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %F %F]%s /Resources %s /Contents %d 0 R%s >>',
            $width * $scale,
            $height * $scale,
            1 === $unit ? '' : ' /UserUnit ' . $unit,
            $this->resources(true),
            $contentId,
            [] === $annotations ? '' : ' /Annots [' . implode(' ', $annotations) . ']'
        ));
    }

    // The whole file: header, the streams, every other object packed into one compressed object stream, then a compressed cross-reference stream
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
        $packed = array_filter($objects, static fn (string $body): bool => !str_contains($body, "\nstream\n"));
        $packId = array_key_last($objects) + 1;
        $header = '';
        $bodies = '';
        foreach ($packed as $id => $body) {
            $header .= $id . ' ' . \strlen($bodies) . ' ';
            $bodies .= $body . "\n";
        }
        $written = array_diff_key($objects, $packed) + [$packId => $this->stream(\sprintf('/Type /ObjStm /N %d /First %d ', \count($packed), \strlen($header)), $header . $bodies)];

        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($written as $id => $body) {
            $offsets[$id] = \strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefId = $packId + 1;
        $offsets[$xrefId] = \strlen($pdf);
        $indexes = array_flip(array_keys($packed));
        $rows = pack('CNn', 0, 0, 65535);
        for ($id = 1; $id <= $xrefId; ++$id) {
            $rows .= isset($offsets[$id]) ? pack('CNn', 1, $offsets[$id], 0) : pack('CNn', 2, $packId, $indexes[$id]);
        }

        return $pdf . $xrefId . " 0 obj\n" . $this->stream(\sprintf('/Type /XRef /Size %d /W [1 4 2] /Root 1 0 R ', $xrefId + 1), $rows) . \sprintf("\nendobj\nstartxref\n%d\n%%%%EOF\n", $offsets[$xrefId]);
    }

    // A stream object of the given dictionary entries, its content compressed by zlib to keep large charts light
    private function stream(string $entries, string $content): string
    {
        $compressed = (string) gzcompress($content, 9);

        return \sprintf("<< %s/Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream", $entries, \strlen($compressed), $compressed);
    }

    // Adds an object to the document, returning its number
    private function addObject(string $body): int
    {
        $id = self::FIRST_FREE_OBJECT + \count($this->objects);
        $this->objects[$id] = $body;

        return $id;
    }

    // Fonts and graphic state everywhere, the forms and images only on pages since a form never draws another
    private function resources(bool $onPage): string
    {
        $drawn = $this->forms + $this->images;
        $forms = $onPage && [] !== $drawn
            ? ' /XObject << ' . implode(' ', array_map(static fn (string $name, int $id): string => '/' . $name . ' ' . $id . ' 0 R', array_keys($drawn), $drawn)) . ' >>'
            : '';

        return '<< /Font << /F1 3 0 R /F2 4 0 R >> /ExtGState << /GS1 5 0 R >>' . $forms . ' >>';
    }
}
