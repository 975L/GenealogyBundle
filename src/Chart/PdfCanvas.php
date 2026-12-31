<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The drawing operations of a PDF content stream, in millimetres with y going down like a screen, text in the standard Helvetica, or in the fonts the document embeds
class PdfCanvas
{
    // Helvetica's advance widths (thousandths of an em) for the printable ASCII range, from its Adobe font metrics
    private const array WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    // Width of the characters past ASCII (accented letters, dash), close to a lower case letter's
    private const int DEFAULT_WIDTH = 580;

    // Width of the middle dot between two parts of a line
    private const int DOT_WIDTH = 278;

    // Spaces and hyphens Windows-1252 lacks, written as their usual form rather than embedding a font for them
    private const array PLAIN = ["\u{202F}" => "\u{00A0}", "\u{2009}" => "\u{00A0}", "\u{2011}" => '-'];

    // The operations drawn, a text kept apart until the font of the document is known
    /** @var list<string|array{text: string, x: float, y: float, size: float, degrees: float, bold: bool, anchor: string}> */
    private array $operations = [];

    // The areas leading to an address, in the millimetres of the drawing, laid on the pages by SheetPrinter
    /** @var list<array{x: float, y: float, width: float, height: float, url: string}> */
    private array $links = [];

    // Drawn in the style of the application when one is given, in the colours asked for otherwise
    public function __construct(
        private readonly ?PrintStyleInterface $printStyle = null,
    ) {
    }

    // The width of a text at a font size, in the unit of that size
    public static function textWidth(string $text, float $size, bool $bold = false): float
    {
        $total = 0;
        foreach (mb_str_split($text) as $char) {
            $code = mb_ord($char);
            $total += match (true) {
                $code >= 32 && $code <= 126 => self::WIDTHS[$code - 32],
                '·' === $char => self::DOT_WIDTH,
                default => self::DEFAULT_WIDTH,
            };
        }

        return $total / 1000 * $size * ($bold ? 1.06 : 1.0);
    }

    // What was drawn, ready to be a page or a form, its texts in the fonts given, regular then bold, in Helvetica without them
    /** @param array{EmbeddedFont, EmbeddedFont}|null $fonts */
    public function getContent(?array $fonts = null): string
    {
        return implode('', array_map(static fn (string | array $operation): string => (\is_string($operation) ? $operation : self::written($operation, $fonts)) . "\n", $this->operations));
    }

    // Every text drawn, one after the other, or only those of a weight
    public function getTexts(?bool $bold = null): string
    {
        return implode('', array_column(array_filter($this->operations, static fn (string | array $operation): bool => \is_array($operation) && (null === $bold || $bold === $operation['bold'])), 'text'));
    }

    // An area of the drawing leading to an address once printed on screen, given in the drawing's own millimetres whatever the transformation in force
    public function link(float $x, float $y, float $width, float $height, string $url): static
    {
        $this->links[] = ['x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'url' => $url];

        return $this;
    }

    // A line of text leading to an address, its link covering it whatever its anchor
    public function linkedText(string $text, float $x, float $y, float $size, string $anchor, string $url): static
    {
        $width = self::textWidth($text, $size);
        $left = match ($anchor) {
            'start' => $x,
            'end' => $x - $width,
            default => $x - $width / 2,
        };

        return $this->text($text, $x, $y, $size, 0, false, $anchor)->link($left, $y - $size, $width, $size * 1.3, $url);
    }

    // Clickable area for an angled text line, using squares along slanted lines so it does not cover neighbours
    public function turnedLink(float $x, float $y, float $length, float $size, float $degrees, string $url): static
    {
        $angle = deg2rad($degrees);
        [$cos, $sin] = [cos($angle), sin($angle)];
        // The middle of the line's height, about a third of a size above the baseline, the glyphs' up being (sin, -cos)
        [$x, $y] = [$x + $sin * $size * 0.35, $y - $cos * $size * 0.35];
        if (abs($sin) < 0.05 || abs($cos) < 0.05) {
            [$width, $height] = abs($sin) < 0.05 ? [$length, $size * 1.2] : [$size * 1.2, $length];

            return $this->link($x - $width / 2, $y - $height / 2, $width, $height, $url);
        }

        $count = max(1, (int) ceil($length / $size));
        $step = $length / $count;
        for ($index = 0; $index < $count; ++$index) {
            $along = ($index + 0.5) * $step - $length / 2;
            $this->link($x + $cos * $along - $step / 2, $y + $sin * $along - $step / 2, $step, $step, $url);
        }

        return $this;
    }

    /** @return list<array{x: float, y: float, width: float, height: float, url: string}> */
    public function getLinks(): array
    {
        return $this->links;
    }

    // A tick of the colour given, its foot on the baseline, as wide as its size, turned around its left end by an angle in degrees, standing for a record attesting a date: Helvetica in WinAnsi has none
    public function tick(float $x, float $y, float $size, array $rgb, float $degrees = 0.0): static
    {
        $this->strokeColor($rgb, $size * 0.14);

        [$cos, $sin] = [cos(deg2rad($degrees)) * $size, sin(deg2rad($degrees)) * $size];
        $points = array_map(static fn (array $point): string => self::number($x + $point[0] * $cos - $point[1] * $sin) . ' ' . self::number($y + $point[0] * $sin + $point[1] * $cos), [[0.08, -0.32], [0.34, -0.06], [0.82, -0.72]]);

        return $this->raw(\sprintf('%s m %s l %s l S', ...$points));
    }

    // Saves the graphic state, so that a clip or a transformation ends with restore()
    public function save(): static
    {
        return $this->raw('q');
    }

    // Restores the graphic state the last save() kept
    public function restore(): static
    {
        return $this->raw('Q');
    }

    // Moves, rotates or scales what is drawn next, as the six numbers of a PDF matrix
    public function transform(float $a, float $b, float $c, float $d, float $e, float $f): static
    {
        return $this->raw(\sprintf('%s %s %s %s %s %s cm', ...array_map(self::number(...), [$a, $b, $c, $d, $e, $f])));
    }

    // Limits what is drawn next to a rectangle
    public function clip(float $x, float $y, float $width, float $height): static
    {
        return $this->raw(\sprintf('%s %s %s %s re W n', self::number($x), self::number($y), self::number($width), self::number($height)));
    }

    // Colors as red, green and blue between 0 and 1, an opacity going through a graphic state the document declares
    public function fillColor(array $rgb, bool $translucent = false): static
    {
        return $this->raw(\sprintf('%s %s %s rg%s', ...[...$this->color($rgb), $translucent ? ' /GS1 gs' : '']));
    }

    // The color and width of the lines drawn next, their ends rounded
    public function strokeColor(array $rgb, float $width): static
    {
        return $this->raw(\sprintf('%s %s %s RG %s w 1 J', ...[...$this->color($rgb), self::number($width)]));
    }

    // A colour as the style prints it, written for the content stream
    /**
     * @param list<float> $rgb
     *
     * @return list<string>
     */
    private function color(array $rgb): array
    {
        return array_map(self::number(...), $this->printStyle?->color($rgb) ?? $rgb);
    }

    // A rectangle, filled by default, or stroked or both as the PDF painting operator given says
    public function rectangle(float $x, float $y, float $width, float $height, string $paint = 'f'): static
    {
        return $this->raw(\sprintf('%s %s %s %s re %s', self::number($x), self::number($y), self::number($width), self::number($height), $paint));
    }

    // A straight stroked line between two points
    public function line(float $x0, float $y0, float $x1, float $y1): static
    {
        return $this->raw(\sprintf('%s %s m %s %s l S', self::number($x0), self::number($y0), self::number($x1), self::number($y1)));
    }

    // A stroked line through several points, dashed when asked
    /** @param list<array{float, float}> $points */
    public function polyline(array $points, bool $dashed = false): static
    {
        $path = implode(' ', array_map(static fn (array $point, int $index): string => \sprintf('%s %s %s', self::number($point[0]), self::number($point[1]), 0 === $index ? 'm' : 'l'), $points, array_keys($points)));

        return $this->raw($dashed ? '[1.5 1] 0 d ' . $path . ' S [] 0 d' : $path . ' S');
    }

    // A ring sector around (cx, cy), filled then outlined, or only stroked along its arc when $arcOnly
    public function sector(float $cx, float $cy, float $r0, float $r1, float $a0, float $a1, bool $arcOnly = false): static
    {
        if ($arcOnly) {
            $this->moveTo($cx, $cy, $r0, $a0)->arc($cx, $cy, $r0, $a0, $a1);

            return $this->raw('S');
        }
        $this->moveTo($cx, $cy, $r0, $a0)->lineTo($cx, $cy, $r1, $a0)->arc($cx, $cy, $r1, $a0, $a1)->lineTo($cx, $cy, $r0, $a1)->arc($cx, $cy, $r0, $a1, $a0);

        return $this->raw('h B');
    }

    // A text centred on a point, turned by an angle in degrees (clockwise, as y goes down)
    public function text(string $text, float $x, float $y, float $size, float $degrees = 0.0, bool $bold = false, string $anchor = 'middle'): static
    {
        $this->operations[] = ['text' => strtr($text, self::PLAIN), 'x' => $x, 'y' => $y, 'size' => $size, 'degrees' => $degrees, 'bold' => $bold, 'anchor' => $anchor];

        return $this;
    }

    // Draws a form the document holds, by its name
    public function form(string $name): static
    {
        return $this->raw('/' . $name . ' Do');
    }

    // Draws an image the document holds, by its name, from its top left corner
    public function image(string $name, float $x, float $y, float $width, float $height): static
    {
        return $this->save()->transform($width, 0, 0, -$height, $x, $y + $height)->form($name)->restore();
    }

    // Starts a path at a point of a circle around (cx, cy)
    private function moveTo(float $cx, float $cy, float $radius, float $angle): static
    {
        return $this->raw(\sprintf('%s %s m', self::number($cx + $radius * cos($angle)), self::number($cy + $radius * sin($angle))));
    }

    // Extends the path straight to a point of a circle around (cx, cy)
    private function lineTo(float $cx, float $cy, float $radius, float $angle): static
    {
        return $this->raw(\sprintf('%s %s l', self::number($cx + $radius * cos($angle)), self::number($cy + $radius * sin($angle))));
    }

    // An arc as Bézier curves of at most a quarter turn each, the usual approximation of a circle
    private function arc(float $cx, float $cy, float $radius, float $from, float $to): static
    {
        $steps = max(1, (int) ceil(abs($to - $from) / (M_PI / 2)));
        $step = ($to - $from) / $steps;
        $handle = 4 / 3 * tan($step / 4) * $radius;
        for ($i = 0; $i < $steps; ++$i) {
            $a0 = $from + $i * $step;
            $a1 = $a0 + $step;
            $this->raw(\sprintf(
                '%s %s %s %s %s %s c',
                self::number($cx + $radius * cos($a0) - $handle * sin($a0)),
                self::number($cy + $radius * sin($a0) + $handle * cos($a0)),
                self::number($cx + $radius * cos($a1) + $handle * sin($a1)),
                self::number($cy + $radius * sin($a1) - $handle * cos($a1)),
                self::number($cx + $radius * cos($a1)),
                self::number($cy + $radius * sin($a1))
            ));
        }

        return $this;
    }

    // Appends a PDF operation to the content
    private function raw(string $operation): static
    {
        $this->operations[] = $operation;

        return $this;
    }

    // A text as PDF writes it, an embedded font being narrowed to the width Helvetica takes, so that the drawing is laid out the same in both
    /**
     * @param array{text: string, x: float, y: float, size: float, degrees: float, bold: bool, anchor: string} $drawn
     * @param array{EmbeddedFont, EmbeddedFont}|null                                                           $fonts
     */
    private static function written(array $drawn, ?array $fonts): string
    {
        ['text' => $text, 'size' => $size, 'bold' => $bold] = $drawn;
        $angle = deg2rad($drawn['degrees']);
        $cos = cos($angle);
        $sin = sin($angle);
        $width = self::textWidth($text, $size, $bold);
        $shift = 'middle' === $drawn['anchor'] ? $width / 2 : 0.0;
        $font = $fonts[(int) $bold] ?? null;
        $natural = $font?->textWidth($text, $size) ?? 0.0;

        return \sprintf(
            'BT /F%d %s Tf%s %s %s %s %s %s %s Tm %s Tj ET',
            $bold ? 2 : 1,
            self::number($size),
            $natural > 0.0 ? ' ' . self::number($width / $natural * 100) . ' Tz' : '',
            self::number($cos),
            self::number($sin),
            self::number($sin),
            self::number(-$cos),
            self::number($drawn['x'] - $shift * $cos),
            self::number($drawn['y'] - $shift * $sin),
            null === $font ? '(' . self::escape($text) . ')' : '<' . $font->encode($text) . '>'
        );
    }

    // A number as PDF writes it: no exponent, three decimals at most
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }

    // A text in the WinAnsi encoding of the standard fonts, its brackets and backslashes escaped
    private static function escape(string $text): string
    {
        $encoded = (string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return strtr($encoded, ['\\' => '\\\\', '(' => '\(', ')' => '\)']);
    }
}
