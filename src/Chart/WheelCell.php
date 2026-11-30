<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The ring sector of one ancestor, between two radii and two angles (radians, clockwise from the right), with its color and its lines of text
final readonly class WheelCell
{
    /**
     * @param list<float>     $rgb
     * @param list<WheelText> $texts
     */
    public function __construct(
        public int $number,
        public float $innerRadius,
        public float $outerRadius,
        public float $fromAngle,
        public float $toAngle,
        public array $rgb,
        public array $texts,
    ) {
    }
}
