<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A chart drawn in millimetres (y down), the box holding it (left, top, right, bottom), the size of its smallest text, the address its QR code leads to and the reference written under it, none when empty, ready to be printed by SheetPrinter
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
