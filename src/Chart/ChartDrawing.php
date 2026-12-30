<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A chart in millimetres with bounding box, smallest text size, QR code address and caption, ready for SheetPrinter
final readonly class ChartDrawing
{
    /** @param array{float, float, float, float} $bounds */
    public function __construct(
        public PdfCanvas $canvas,
        public array $bounds,
        public float $smallest,
        public string $url = '',
        public string $reference = '',
    ) {
    }

    // Width of the drawing
    public function width(): float
    {
        return $this->bounds[2] - $this->bounds[0];
    }

    // Height of the drawing
    public function height(): float
    {
        return $this->bounds[3] - $this->bounds[1];
    }
}
