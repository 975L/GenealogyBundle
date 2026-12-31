<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// What a wheel prints and where, told from its data rather than its PDF, so that two versions of a sheet are compared whatever the colours chosen and the file drawn
final class SheetMarks
{
    // The longest piece of a sector or a border placed at once, and the room around what is placed for the width of its lines (mm)
    private const float PIECE = 10.0;
    private const float MARGIN = 1.0;

    /** @var list<array{string, float, float, float, float}> what is printed, then its left, top, right and bottom */
    private array $marks = [];

    // The marks of the sectors, texts, ticks and borders of a wheel
    public static function of(WheelLayout $layout): self
    {
        $marks = new self();
        foreach ($layout->cells as $cell) {
            $marks->sector($cell);
            array_map($marks->text(...), $cell->texts);
            foreach ($cell->ticks as $tick) {
                $marks->turned(\sprintf('tick %.3F %.3F %.3F %.3F', $tick->x, $tick->y, $tick->size, $tick->degrees), $tick->x, $tick->y, $tick->size, $tick->size, $tick->degrees);
            }
        }
        array_map($marks->border(...), $layout->borders);

        return $marks;
    }

    // A line of text centred on its place
    public function text(WheelText $text): void
    {
        if ('' !== $text->text) {
            $this->turned(\sprintf('%s %s %.3F %.3F %.3F %.3F %d', self::kind($text->text), $text->text, $text->x, $text->y, $text->size, $text->degrees, $text->bold), $text->x, $text->y, PdfCanvas::textWidth($text->text, $text->size, $text->bold), $text->size, $text->degrees);
        }
    }

    // Tells a text drawn in the embedded font from one in Helvetica, whose sheets printed before had question marks in its place
    private static function kind(string $text): string
    {
        return EmbeddedFont::isNeededBy($text) ? 'embedded' : 'text';
    }

    // Anything else printed in a box
    public function box(string $what, float $left, float $top, float $right, float $bottom): void
    {
        $this->marks[] = [$what, $left, $top, $right, $bottom];
    }

    // The fingerprint of each sheet by its name: what it prints and the lines it is cut along, the blank ones left out, the last one always holding the QR code
    /** @return array<string, string> */
    public function sheets(SheetGrid $grid): array
    {
        $printed = [];
        foreach ($this->marks as [$what, $left, $top, $right, $bottom]) {
            foreach (self::places($left - $grid->left, $right - $grid->left, $grid->tileWidth, \count($grid->columns)) as $column) {
                foreach (self::places($top - $grid->top, $bottom - $grid->top, $grid->tileHeight, \count($grid->rows)) as $row) {
                    $printed[$row][$column][$what] = true;
                }
            }
        }

        $sheets = [];
        foreach (array_keys($grid->rows) as $row) {
            foreach (array_keys($grid->columns) as $column) {
                $marks = array_keys($printed[$row][$column] ?? []);
                $last = $grid->isLast($column, $row);
                if ([] !== $marks || $last) {
                    sort($marks, \SORT_STRING);
                    $sheets[$grid->name($column, $row)] = substr(hash('sha256', implode("\n", [...$marks, \sprintf('sheet %d %d %d', $column > 0, $row > 0, $last)])), 0, 16);
                }
            }
        }

        return $sheets;
    }

    // The columns, or the rows, a mark touches
    /** @return list<int> */
    private static function places(float $from, float $to, float $size, int $count): array
    {
        $first = max(0, (int) floor(($from - self::MARGIN) / $size));
        $last = min($count - 1, (int) floor(($to + self::MARGIN) / $size));

        return $first > $last ? [] : range($first, $last);
    }

    // A sector, placed piece by piece, its box alone reaching sheets it does not print on
    private function sector(WheelCell $cell): void
    {
        $what = \sprintf('sector %.3F %.3F %.5F %.5F %s', $cell->innerRadius, $cell->outerRadius, $cell->fromAngle, $cell->toAngle, $cell->color());
        $this->ring($what, $cell->innerRadius, $cell->outerRadius, $cell->fromAngle, $cell->toAngle);
    }

    // A border: an arc as a whole, a line told piece by piece, so that one growing outwards leaves the sheets nearer to the centre as they are
    private function border(WheelBorder $border): void
    {
        if ($border->isArc()) {
            $this->ring(\sprintf('arc %.3F %.5F %.5F %.3F', $border->fromRadius, $border->fromAngle, $border->toAngle, $border->width), $border->fromRadius, $border->fromRadius, $border->fromAngle, $border->toAngle);

            return;
        }
        for ($from = $border->fromRadius; $from < $border->toRadius; $from += self::PIECE) {
            $to = min($from + self::PIECE, $border->toRadius);
            $this->ring(\sprintf('line %.3F %.3F %.5F %.3F', $from, $to, $border->fromAngle, $border->width), $from, $to, $border->fromAngle, $border->fromAngle);
        }
    }

    // A part of a ring, cut along its depth and its arc into pieces small enough for their boxes to follow it
    private function ring(string $what, float $inner, float $outer, float $from, float $to): void
    {
        $deep = max(1, (int) ceil(($outer - $inner) / self::PIECE));
        $wide = max(1, (int) ceil(($to - $from) * $outer / self::PIECE));
        for ($i = 0; $i < $deep; ++$i) {
            $radii = [$inner + ($outer - $inner) * $i / $deep, $inner + ($outer - $inner) * ($i + 1) / $deep];
            for ($j = 0; $j < $wide; ++$j) {
                $angles = [$from + ($to - $from) * $j / $wide, $from + ($to - $from) * ($j + 1) / $wide];
                $x = [$radii[0] * cos($angles[0]), $radii[1] * cos($angles[0]), $radii[0] * cos($angles[1]), $radii[1] * cos($angles[1])];
                $y = [$radii[0] * sin($angles[0]), $radii[1] * sin($angles[0]), $radii[0] * sin($angles[1]), $radii[1] * sin($angles[1])];
                $this->box($what, min($x), min($y), max($x), max($y));
            }
        }
    }

    // A line of text or a tick turned around its place, from the top of its letters to below its baseline
    private function turned(string $what, float $x, float $y, float $width, float $size, float $degrees): void
    {
        [$cos, $sin] = [cos(deg2rad($degrees)), sin(deg2rad($degrees))];
        $corners = [];
        foreach ([-$width / 2, $width / 2] as $along) {
            foreach ([-$size, 0.4 * $size] as $across) {
                $corners[] = [$x + $along * $cos - $across * $sin, $y + $along * $sin + $across * $cos];
            }
        }
        [$xs, $ys] = [array_column($corners, 0), array_column($corners, 1)];
        $this->box($what, min($xs), min($ys), max($xs), max($ys));
    }
}
