<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A border between branches: a line along a radius when both angles are equal, an arc when both radii are
final readonly class WheelBorder
{
    public function __construct(
        public float $fromRadius,
        public float $toRadius,
        public float $fromAngle,
        public float $toAngle,
        public float $width,
    ) {
    }

    public function isArc(): bool
    {
        return $this->fromRadius === $this->toRadius;
    }
}
