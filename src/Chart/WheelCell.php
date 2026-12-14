<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The ring sector of one ancestor, between two radii and two angles (radians, clockwise from the right), with its color, its lines of text and the ticks of its dates
final readonly class WheelCell
{
    /**
     * @param list<float>     $rgb
     * @param list<WheelText> $texts
     * @param list<WheelTick> $ticks
     */
    public function __construct(
        public int $number,
        public float $innerRadius,
        public float $outerRadius,
        public float $fromAngle,
        public float $toAngle,
        public array $rgb,
        public array $texts,
        public array $ticks = [],
    ) {
    }

    // The outline of the sector as the path of an SVG, a full ring drawn as two circles to be filled by the even-odd rule, the centre as a disc
    public function path(): string
    {
        if ($this->toAngle - $this->fromAngle > 2 * M_PI - 1e-6) {
            return self::circle($this->outerRadius) . ($this->innerRadius > 0 ? self::circle($this->innerRadius) : '');
        }

        $large = $this->toAngle - $this->fromAngle > M_PI ? 1 : 0;

        return 'M' . self::point($this->outerRadius, $this->fromAngle)
            . sprintf('A%.2F %.2F 0 %d 1 ', $this->outerRadius, $this->outerRadius, $large) . self::point($this->outerRadius, $this->toAngle)
            . 'L' . self::point($this->innerRadius, $this->toAngle)
            . sprintf('A%.2F %.2F 0 %d 0 ', $this->innerRadius, $this->innerRadius, $large) . self::point($this->innerRadius, $this->fromAngle) . 'Z';
    }

    // The colour of the sector as the pages write it
    public function color(): string
    {
        return vsprintf('#%02x%02x%02x', array_map(static fn (float $value): int => (int) round(255 * $value), $this->rgb));
    }

    // A point at a radius and an angle, as a path writes it
    private static function point(float $radius, float $angle): string
    {
        return sprintf('%.2F %.2F', $radius * cos($angle), $radius * sin($angle));
    }

    // A circle around the centre, in two halves
    private static function circle(float $radius): string
    {
        return sprintf('M%1$.2F 0A%1$.2F %1$.2F 0 1 1 -%1$.2F 0A%1$.2F %1$.2F 0 1 1 %1$.2F 0Z', $radius);
    }
}
