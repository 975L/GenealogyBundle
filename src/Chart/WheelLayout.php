<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\EventActs;

// The ancestor wheel at print size, in millimetres around its centre: each ancestor's angle follows the branches known above them, the farther ones counting less so that thin early branches keep room for their names, and each grandparent's branch has its hue
final readonly class WheelLayout
{
    // How much a generation counts compared to the one below it
    private const float DECAY = 0.85;

    // Smallest text size, about 6 pt once printed
    public const float MIN_FONT = 2.2;

    // Radius of the centre, width of the first rings then of the others
    private const float CENTRE = 28.0;
    private const float INNER_RING = 28.0;
    private const float OUTER_RING = 36.0;

    // What stands in a line for the tick of the birth and of the death until it is placed, counted one size wide
    private const string BIRTH_TICK = "\x01";
    private const string DEATH_TICK = "\x02";

    // The hue of each grandparent's branch, by Sosa number
    public const array HUES = [4 => 205, 5 => 140, 6 => 30, 7 => 330];

    // Width of the borders between the parents', the grandparents' and the great-grandparents' branches
    private const array BORDER_WIDTHS = [2 => 1.6, 3 => 1.0, 4 => 0.5];

    /**
     * @param list<WheelCell>   $cells
     * @param list<WheelBorder> $borders
     * @param list<float>       $extent  left, top, right and bottom of what is drawn
     */
    private function __construct(
        public array $cells,
        public array $borders,
        public array $extent,
    ) {
    }

    // The wheel of a tree, each ancestor named with their id, their dates translated by $trans and ticked where $act gives the address of the record attesting them (EventActs::url()), no tick drawn without it
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param (\Closure(Person|Family, string): ?string)|null     $act
     */
    public static function of(AncestorTree $tree, \Closure $trans, ?\Closure $act = null): self
    {
        $act ??= static fn (Person | Family $record, string $date): ?string => null;
        $spans = self::spans($tree, self::weights($tree));
        $radii = self::radii($tree->getGenerations());
        $cells = [];
        foreach ($tree->people as $number => $person) {
            $acts = array_filter([self::BIRTH_TICK => $act($person, 'birth'), self::DEATH_TICK => $act($person, 'death')], static fn (?string $url): bool => null !== $url);
            $dates = [self::dated(EventActs::lifeSpan($person, $trans), $acts), self::dated(EventActs::lifeSpan($person, $trans, false), $acts)];
            $cells[] = self::cell($number, $person, $radii, $spans[$number], $person->getXref(), $dates, $acts);
        }

        return new self($cells, self::borders($tree, $radii, $spans), self::extent($cells));
    }

    // The color of an ancestor: grey for the person and the parents, then their grandparent's hue, lighter outwards, a shade apart for men and women
    /** @return list<float> */
    public static function color(int $number, Sex $sex): array
    {
        $generation = AncestorTree::generation($number);
        if ($generation < 3) {
            return 1 === $generation ? [0.933, 0.933, 0.933] : [0.863, 0.863, 0.863];
        }

        return self::hsl(self::HUES[$number >> ($generation - 3)], Sex::Male === $sex ? 0.45 : 0.30, min(0.92, 0.70 + 0.02 * $generation));
    }

    // Red, green and blue between 0 and 1 from a hue in degrees, a saturation and a lightness
    /** @return list<float> */
    public static function hsl(float $hue, float $saturation, float $lightness): array
    {
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $sector = $hue / 60;
        $second = $chroma * (1 - abs(fmod($sector, 2) - 1));
        $rgb = match ((int) $sector % 6) {
            0 => [$chroma, $second, 0.0],
            1 => [$second, $chroma, 0.0],
            2 => [0.0, $chroma, $second],
            3 => [0.0, $second, $chroma],
            4 => [$second, 0.0, $chroma],
            default => [$chroma, 0.0, $second],
        };
        $light = $lightness - $chroma / 2;

        return array_map(static fn (float $value): float => round($value + $light, 3), $rgb);
    }

    // Each ancestor counts for one, plus their parents' weight lessened by the decay
    private static function weights(AncestorTree $tree): array
    {
        $weights = [];
        foreach (array_reverse(array_keys($tree->people)) as $number) {
            $weights[$number] = 1 + self::DECAY * (($weights[2 * $number] ?? 0) + ($weights[2 * $number + 1] ?? 0));
        }

        return $weights;
    }

    // Father and mother share their child's angle by weight, the whole wheel starting at the bottom
    private static function spans(AncestorTree $tree, array $weights): array
    {
        $spans = [1 => [-1.5 * M_PI, 0.5 * M_PI]];
        foreach (array_keys($tree->people) as $number) {
            if (1 === $number) {
                continue;
            }
            $child = $number >> 1;
            [$from, $to] = $spans[$child];
            $father = $weights[2 * $child] ?? 0;
            $share = ($to - $from) * $father / ($father + ($weights[2 * $child + 1] ?? 0));
            $spans[$number] = 0 === $number % 2 ? [$from, $from + $share] : [$from + $share, $to];
        }

        return $spans;
    }

    // Outer radius of each generation
    private static function radii(int $generations): array
    {
        $radii = [0.0, self::CENTRE];
        for ($generation = 2; $generation <= $generations; ++$generation) {
            $radii[$generation] = $radii[$generation - 1] + ($generation <= 4 ? self::INNER_RING : self::OUTER_RING);
        }

        return $radii;
    }

    // The sector of one ancestor, its texts across it when it is wide enough, along the radius otherwise, $dates holding the life span in full then in years, $acts the records its ticks lead to
    /**
     * @param array{string, string} $dates
     * @param array<string, string> $acts
     */
    private static function cell(int $number, Person $person, array $radii, array $span, string $xref, array $dates, array $acts): WheelCell
    {
        $generation = AncestorTree::generation($number);
        [$from, $to] = $span;
        $inner = $radii[$generation - 1];
        $outer = $radii[$generation];
        $rgb = self::color($number, $person->getSex());
        $texts = match (true) {
            1 === $generation => self::centreTexts($person, $outer, $xref, $dates),
            ($outer + $inner) / 2 * ($to - $from) > ($outer - $inner) * 1.3 => self::acrossTexts($number, $person, $inner, $outer, [$from, $to], $xref, $dates),
            default => self::radialTexts($number, $person, $inner, $outer, [$from, $to], $xref, $dates),
        };

        return new WheelCell($number, $inner, $outer, $from, $to, $rgb, ...self::ticked($texts, $acts));
    }

    // A life span with the places of its ticks, before the birth and after the death
    /** @param array<string, string> $acts */
    private static function dated(string $span, array $acts): string
    {
        return '' === $span ? '' : (isset($acts[self::BIRTH_TICK]) ? self::BIRTH_TICK : '') . $span . (isset($acts[self::DEATH_TICK]) ? self::DEATH_TICK : '');
    }

    // The width of a line at a font size, its ticks included
    private static function width(string $text, float $size, bool $bold = false): float
    {
        $written = str_replace([self::BIRTH_TICK, self::DEATH_TICK], '', $text);

        return PdfCanvas::textWidth($written, $size, $bold) + (\strlen($text) - \strlen($written)) * $size;
    }

    // The lines of a sector cut around their ticks, each piece and each tick centred on its own place along the line
    /**
     * @param list<WheelText>       $lines
     * @param array<string, string> $acts
     *
     * @return array{list<WheelText>, list<WheelTick>}
     */
    private static function ticked(array $lines, array $acts): array
    {
        $texts = [];
        $ticks = [];
        foreach ($lines as $line) {
            $pieces = preg_split('/([' . self::BIRTH_TICK . self::DEATH_TICK . '])/', $line->text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
            if (\count($pieces) < 2) {
                $texts[] = $line;
                continue;
            }
            $angle = deg2rad($line->degrees);
            $along = -self::width($line->text, $line->size, $line->bold) / 2;
            foreach ($pieces as $piece) {
                $width = self::width($piece, $line->size, $line->bold);
                // The spaces around a piece move it, an SVG not drawing them
                $start = $along + $width - self::width(ltrim($piece, ' '), $line->size, $line->bold);
                $middle = $start + self::width(trim($piece, ' '), $line->size, $line->bold) / 2;
                [$x, $y] = [$line->x + $middle * cos($angle), $line->y + $middle * sin($angle)];
                if (isset($acts[$piece])) {
                    $ticks[] = new WheelTick($x, $y, $line->size, $line->degrees, $acts[$piece]);
                } else {
                    $texts[] = new WheelText(trim($piece, ' '), $x, $y, $line->size, $line->degrees, $line->bold);
                }
                $along += $width;
            }
        }

        return [$texts, $ticks];
    }

    // The person in the centre disc
    /** @param array{string, string} $dates */
    private static function centreTexts(Person $person, float $radius, string $xref, array $dates): array
    {
        $given = $person->getGivenNames();
        $givenSize = min(3.4, ($radius * 1.8) / max(1.0, PdfCanvas::textWidth($given, 1)));
        [$span, $datesSize] = self::fittedDates($dates, 3.6, $radius * 1.8);

        return [
            new WheelText(mb_strtoupper($person->getSurname()), 0, -5, 5, 0, true),
            new WheelText($given, 0, 1.5, $givenSize, 0),
            new WheelText($span, 0, 7, $datesSize, 0),
            new WheelText($xref, 0, 12, 2.6, 0),
        ];
    }

    // A wide sector: short lines across it, turned to be read from outside
    /**
     * @param array{float, float}   $angles
     * @param array{string, string} $dates
     */
    private static function acrossTexts(int $number, Person $person, float $inner, float $outer, array $angles, string $xref, array $dates): array
    {
        [$from, $to] = $angles;
        $bold = AncestorTree::generation($number) <= 3;
        $lines = [[mb_strtoupper($person->getSurname()), 1.0, $bold], [$person->getGivenNames(), 1.0, false], [$dates[1], 0.85, false], [$xref, 0.7, false]];
        $widest = max(array_map(static fn (array $line): float => self::width($line[0], $line[1], $line[2]), $lines));
        $middle = ($from + $to) / 2;
        $radius = ($inner + $outer) / 2;
        $room = $radius * ($to - $from) - 2;
        $size = min(4.4, ($outer - $inner) / 5.2, $room / max(1.0, $widest));

        // The dates in full on the years' line, smaller when needed, the names keeping the size the years allowed
        [$span, $datesSize] = self::fittedDates($dates, $size * 0.85, $room);
        $lines[2] = [$span, $datesSize / $size, false];
        $degrees = rad2deg($middle) + 90 + (sin($middle) > 0 ? 180 : 0);
        $texts = [];
        foreach ($lines as $index => [$text, $scale, $lineBold]) {
            $texts[] = self::placed($text, $radius, $middle, (-1.6 + 1.1 * $index) * $size, $size * $scale, $degrees, $lineBold);
        }

        return $texts;
    }

    // A narrow sector: lines along the radius, as many as its narrowest side holds at a readable size, the dates in full when they still let it, the years otherwise
    /**
     * @param array{float, float}   $angles
     * @param array{string, string} $dates
     */
    private static function radialTexts(int $number, Person $person, float $inner, float $outer, array $angles, string $xref, array $dates): array
    {
        [$from, $to] = $angles;
        $width = $inner * ($to - $from);
        [$lines, $size] = self::radialLines($person, $dates[0], $xref, $width, $outer - $inner);
        if ($size < self::MIN_FONT) {
            [$lines, $size] = self::radialLines($person, $dates[1], $xref, $width, $outer - $inner);
        }
        $size = max($size, self::MIN_FONT * 0.85);
        $middle = ($from + $to) / 2;
        $degrees = rad2deg($middle) + (cos($middle) < 0 ? 180 : 0);
        $texts = [];
        foreach ($lines as $index => $text) {
            $offset = ($index - (\count($lines) - 1) / 2) * $size * 1.15 + 0.35 * $size;
            $texts[] = self::placed($text, ($inner + $outer) / 2, $middle, $offset, $size, $degrees, AncestorTree::generation($number) <= 3);
        }

        return $texts;
    }

    // The first way of cutting a narrow sector's texts into lines that holds at a readable size, all the given names before the first alone, the id always kept; the last one otherwise, with its size
    /** @return array{list<string>, float} */
    private static function radialLines(Person $person, string $dates, string $xref, float $width, float $depth): array
    {
        $surname = mb_strtoupper($person->getSurname());
        $candidates = [];
        foreach (array_unique([$person->getGivenNames(), $person->getFirstName()]) as $given) {
            $candidates[] = [$surname, trim($given . '  ' . $dates), $xref];
            $candidates[] = [trim($surname . ' ' . $given), trim($dates . '  ·  ' . $xref, ' ·')];
        }
        $candidates[] = [trim($surname . ' ' . $person->getFirstName() . ' ' . trim($dates . ' · ' . $xref, ' ·'))];
        $lines = [];
        $size = 0.0;
        foreach ($candidates as $lines) {
            $widest = max(array_map(static fn (string $line): float => self::width($line, 1), $lines));
            $size = min(3.4, $width / (\count($lines) * 1.25), ($depth - 3) / max(1.0, $widest));
            if ($size >= self::MIN_FONT) {
                break;
            }
        }

        return [$lines, $size];
    }

    // The life span in full and its size when it holds in the room at no less than the smallest readable size, else the years at the size given
    /**
     * @param array{string, string} $dates
     *
     * @return array{string, float}
     */
    private static function fittedDates(array $dates, float $size, float $room): array
    {
        $fullSize = min($size, $room / max(1.0, self::width($dates[0], 1)));

        return $fullSize >= self::MIN_FONT ? [$dates[0], $fullSize] : [$dates[1], $size];
    }

    // A line placed at a point of the sector, moved across its own direction by an offset
    private static function placed(string $text, float $radius, float $angle, float $offset, float $size, float $degrees, bool $bold): WheelText
    {
        $turn = deg2rad($degrees);

        return new WheelText($text, $radius * cos($angle) - $offset * sin($turn), $radius * sin($angle) + $offset * cos($turn), $size, $degrees, $bold);
    }

    // Thick borders between the parents' branches, thinner between the grandparents' and the great-grandparents', each running out to the last generation along its edge
    private static function borders(AncestorTree $tree, array $radii, array $spans): array
    {
        $borders = [];
        foreach (array_keys($tree->people) as $number) {
            $generation = AncestorTree::generation($number);
            if (!isset(self::BORDER_WIDTHS[$generation])) {
                continue;
            }
            $width = self::BORDER_WIDTHS[$generation];
            [$from, $to] = $spans[$number];
            $inner = $radii[$generation - 1];
            $borders[] = new WheelBorder($inner, $radii[self::edgeDepth($tree, $number, false)], $from, $from, $width);
            $borders[] = new WheelBorder($inner, $radii[self::edgeDepth($tree, $number, true)], $to, $to, $width);
            $borders[] = new WheelBorder($inner, $inner, $from, $to, $width);
        }

        return $borders;
    }

    // The last generation along a branch's first edge (the father's side) or last edge (the mother's side)
    private static function edgeDepth(AncestorTree $tree, int $number, bool $last): int
    {
        while (true) {
            [$near, $far] = $last ? [2 * $number + 1, 2 * $number] : [2 * $number, 2 * $number + 1];
            $next = $tree->has($near) ? $near : ($tree->has($far) ? $far : null);
            if (null === $next) {
                return AncestorTree::generation($number);
            }
            $number = $next;
        }
    }

    // The box around every sector, sampled along their arcs
    private static function extent(array $cells): array
    {
        $extent = [0.0, 0.0, 0.0, 0.0];
        foreach ($cells as $cell) {
            $steps = max(2, (int) (($cell->toAngle - $cell->fromAngle) * $cell->outerRadius / 20) + 2);
            for ($i = 0; $i <= $steps; ++$i) {
                $angle = $cell->fromAngle + ($cell->toAngle - $cell->fromAngle) * $i / $steps;
                foreach ([$cell->innerRadius, $cell->outerRadius] as $radius) {
                    $extent = [min($extent[0], $radius * cos($angle)), min($extent[1], $radius * sin($angle)), max($extent[2], $radius * cos($angle)), max($extent[3], $radius * sin($angle))];
                }
            }
        }

        return $extent;
    }
}
