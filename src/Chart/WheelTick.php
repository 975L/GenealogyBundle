<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A tick of the wheel beside a date a record attests, leading to its scan: its middle on the baseline of its line, turned with it, as wide as its size
final readonly class WheelTick
{
    public function __construct(
        public float $x,
        public float $y,
        public float $size,
        public float $degrees,
        public string $url,
    ) {
    }
}
