<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A line of text of the wheel, centred on its point and turned by its angle in degrees (clockwise), sizes in millimetres
final readonly class WheelText
{
    public function __construct(
        public string $text,
        public float $x,
        public float $y,
        public float $size,
        public float $degrees,
        public bool $bold = false,
    ) {
    }
}
