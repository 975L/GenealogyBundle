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

    // The border as the path of an SVG, an arc in two halves so that one all around the wheel is drawn too
    public function path(): string
    {
        $point = static fn (float $radius, float $angle): string => sprintf('%.2F %.2F', $radius * cos($angle), $radius * sin($angle));
        $from = 'M' . $point($this->fromRadius, $this->fromAngle);
        if (!$this->isArc()) {
            return $from . 'L' . $point($this->toRadius, $this->toAngle);
        }

        $arc = sprintf('A%.2F %.2F 0 0 1 ', $this->fromRadius, $this->fromRadius);

        return $from . $arc . $point($this->fromRadius, ($this->fromAngle + $this->toAngle) / 2) . $arc . $point($this->fromRadius, $this->toAngle);
    }
}
