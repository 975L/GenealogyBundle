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
use c975L\GenealogyBundle\Service\EventActs;

// A union of spouses related by blood laid out in millimetres (y down), drawn alike as PDF (ImplexPdf) and as SVG on the page: their closest common ancestors on top, with the spouse of each union when the tie goes through one ancestor only, the husband's line down the left, the wife's down the right, their union joining them at the bottom; each date ticked when a record attests it
final readonly class ImplexLayout
{
    // Boxes and their spacing, the axis the common ancestors stand on, the columns of the two lines
    public const float BOX_WIDTH = 70.0;

    public const float BOX_HEIGHT = 11.0;

    private const float ROW = 19.0;

    private const float AXIS = 90.0;

    private const float LEFT = 0.0;

    private const float RIGHT = 110.0;

    // Text sizes
    public const float NAME_SIZE = 3.0;

    public const float DETAIL_SIZE = 2.4;

    // Colours of the common ancestors, of the husband's line, of the wife's line, of a spouse of the ancestor, of the union and of the lines
    private const array ANCESTOR = [0.95, 0.93, 0.88];

    private const array HUSBAND = [0.87, 0.92, 0.96];

    private const array WIFE = [0.97, 0.92, 0.84];

    private const array SPOUSE = [1.0, 1.0, 1.0];

    public const array UNION = [0.54, 0.23, 0.07];

    private const array STROKE = [0.45, 0.45, 0.45];

    private const array BORDER = [0.4, 0.4, 0.4];

    private const array INK = [0.0, 0.0, 0.0];

    /**
     * @param list<array{x: float, y: float, rgb: list<float>, border: list<float>, width: float, url: string}>                                                                                                                               $boxes
     * @param list<array{x0: float, y0: float, x1: float, y1: float, rgb: list<float>, width: float}>                                                                                                                                         $strokes
     * @param list<array{x: float, y: float, rgb: list<float>, line: array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>}, parts: list<array{x: float, text?: string, act?: string}>, url: ?string}> $texts
     * @param array{float, float, float, float}                                                                                                                                                                                               $bounds
     */
    private function __construct(
        public array $boxes,
        public array $strokes,
        public array $texts,
        public array $bounds,
    ) {
    }

    // The drawing of a union, $trans writing a text of the bundle in the reader's language, $act giving the address of the record attesting a date of a person or a family (EventActs::url()), $sheet the address of a person's sheet
    /**
     * @param array{person: Person, other: Person, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship
     * @param \Closure(string, array<string, int|string>): string                                                                          $trans
     * @param \Closure(Person|Family, string): ?string                                                                                     $act
     * @param \Closure(Person): string                                                                                                     $sheet
     */
    public static function of(Family $family, array $kinship, \Closure $trans, \Closure $act, \Closure $sheet): self
    {
        $drawing = ['boxes' => [], 'strokes' => [], 'texts' => []];
        $box = static function (Person $person, float $x, float $y, array $rgb, bool $strong = false) use (&$drawing, $trans, $act, $sheet): void {
            $drawing['boxes'][] = ['x' => $x, 'y' => $y, 'rgb' => $rgb, 'border' => $strong ? self::UNION : self::BORDER, 'width' => $strong ? 0.5 : 0.2, 'url' => $sheet($person)];
            $name = $person->getFullName();
            $size = min(self::NAME_SIZE, self::NAME_SIZE * (self::BOX_WIDTH - 4) / max(1.0, PdfCanvas::textWidth($name, self::NAME_SIZE, true)));
            self::text($drawing, TreeLayout::line([['text' => $name]], $size, true), $x + self::BOX_WIDTH / 2, $y + 4.6, self::INK, $sheet($person));
            $dates = EventActs::lifeSpan($person, $trans);
            self::text($drawing, TreeLayout::line([...TreeLayout::dated($dates, $act($person, 'birth'), $act($person, 'death')), ['text' => ('' !== $dates ? ' · ' : '') . $person->getReference()]], self::DETAIL_SIZE), $x + self::BOX_WIDTH / 2, $y + 8.8, self::INK);
        };
        $stroke = static function (float $x0, float $y0, float $x1, float $y1, array $rgb = self::STROKE, float $width = 0.3) use (&$drawing): void {
            $drawing['strokes'][] = ['x0' => $x0, 'y0' => $y0, 'x1' => $x1, 'y1' => $y1, 'rgb' => $rgb, 'width' => $width];
        };

        $sources = self::ancestors($kinship, $box, $stroke);
        $husband = self::column($kinship['person'], array_reverse($kinship['personLine']), self::LEFT, self::HUSBAND, $sources[0], $box, $stroke);
        $wife = self::column($kinship['other'], array_reverse($kinship['otherLine']), self::RIGHT, self::WIFE, $sources[1], $box, $stroke);

        // The union joining the two spouses under the lowest of them, its dates ticked in the middle
        $y = self::ROW * max(\count($kinship['personLine']), \count($kinship['otherLine'])) + self::BOX_HEIGHT + 5;
        $stroke($husband[0], $husband[1], $husband[0], $y, self::UNION, 0.5);
        $stroke($husband[0], $y, $wife[0], $y, self::UNION, 0.5);
        $stroke($wife[0], $wife[1], $wife[0], $y, self::UNION, 0.5);
        $dates = EventActs::unionDates($family, $trans);
        self::text($drawing, TreeLayout::line([['text' => '× '], ...('' === $dates ? [['text' => '?']] : TreeLayout::dated($dates, $act($family, 'marriage'), $act($family, 'divorce')))], self::NAME_SIZE, true), ($husband[0] + $wife[0]) / 2, $y + 4.5, self::UNION);

        $wide = $kinship['half'] ? self::BOX_WIDTH * 1.75 : self::AXIS;

        return new self($drawing['boxes'], $drawing['strokes'], $drawing['texts'], [self::AXIS - $wide, 0.0, self::AXIS + $wide, $y + 6]);
    }

    // The width of a line of texts and ticks, a tick as wide as the text's size
    /** @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line */
    private static function width(array $line): float
    {
        return array_sum(array_map(static fn (array $part): float => self::advance($part, $line), $line['parts']));
    }

    // How far a part of a line moves the next one, a tick as wide as the text's size
    /**
     * @param array{text?: string, act?: string}                                                            $part
     * @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line
     */
    private static function advance(array $part, array $line): float
    {
        return isset($part['act']) ? $line['size'] : PdfCanvas::textWidth($part['text'] ?? '', $line['size'], $line['bold']);
    }

    // A line of texts centred on a point, its baseline at y, a name leading to the sheet at $url
    /**
     * @param array{boxes: list<mixed>, strokes: list<mixed>, texts: list<mixed>}                           $drawing
     * @param array{text: string, size: float, bold: bool, parts: list<array{text?: string, act?: string}>} $line
     * @param list<float>                                                                                   $rgb
     */
    private static function text(array &$drawing, array $line, float $x, float $y, array $rgb, ?string $url = null): void
    {
        $start = $x - self::width($line) / 2;
        $left = $start;
        $parts = [];
        foreach ($line['parts'] as $part) {
            $parts[] = ['x' => $left, ...$part];
            $left += self::advance($part, $line);
        }
        $drawing['texts'][] = ['x' => $start, 'y' => $y, 'rgb' => $rgb, 'line' => $line, 'parts' => $parts, 'url' => $url];
    }

    // The common ancestors on the first row: a couple side by side, one ancestor in the middle beside the spouse of each union when the tie goes through them alone; the points the husband's and the wife's lines leave from
    /**
     * @param array{half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship
     *
     * @return array{0: array{float, float}, 1: array{float, float}}
     */
    private static function ancestors(array $kinship, \Closure $box, \Closure $stroke): array
    {
        $middle = self::BOX_HEIGHT / 2;
        if (2 === \count($kinship['ancestors'])) {
            $box($kinship['ancestors'][0], self::AXIS - 8 - self::BOX_WIDTH, 0, self::ANCESTOR);
            $box($kinship['ancestors'][1], self::AXIS + 8, 0, self::ANCESTOR);
            $stroke(self::AXIS - 8, $middle, self::AXIS + 8, $middle);

            return [[self::AXIS, $middle], [self::AXIS, $middle]];
        }

        $ancestor = $kinship['ancestors'][0];
        $box($ancestor, self::AXIS - self::BOX_WIDTH / 2, 0, self::ANCESTOR, true);
        if (!$kinship['half']) {
            return [[self::AXIS, self::BOX_HEIGHT], [self::AXIS, self::BOX_HEIGHT]];
        }

        // The other parent of the child heading each line, outside the ancestor
        $sources = [];
        foreach ([[$kinship['personLine'], -1], [$kinship['otherLine'], 1]] as [$line, $side]) {
            $child = $line[array_key_last($line)];
            $spouse = $child->getFather() === $ancestor ? $child->getMother() : $child->getFather();
            $inner = self::AXIS + $side * self::BOX_WIDTH / 2;
            $outer = $inner + $side * 15;
            if (null !== $spouse) {
                $box($spouse, $side < 0 ? $outer - self::BOX_WIDTH : $outer, 0, self::SPOUSE);
            }
            $stroke($inner, $middle, $outer, $middle);
            $sources[] = [($inner + $outer) / 2, $middle];
        }

        return [$sources[0], $sources[1]];
    }

    // A line of people down a column, one row per generation from the common ancestors, joined to the point it leaves from; where its last person, the spouse, stands (x of the middle, bottom)
    /**
     * @param list<Person>        $line
     * @param list<float>         $rgb
     * @param array{float, float} $source
     *
     * @return array{float, float}
     */
    private static function column(Person $spouse, array $line, float $x, array $rgb, array $source, \Closure $box, \Closure $stroke): array
    {
        if ([] === $line) {
            return [$source[0], self::BOX_HEIGHT];
        }

        // From the point it leaves from down to the first box, then each box to the next
        $centre = $x + self::BOX_WIDTH / 2;
        $elbow = self::ROW - (self::ROW - self::BOX_HEIGHT) / 2;
        $stroke($source[0], $source[1], $source[0], $elbow);
        $stroke($source[0], $elbow, $centre, $elbow);
        $stroke($centre, $elbow, $centre, self::ROW);
        foreach ($line as $index => $person) {
            $y = self::ROW * ($index + 1);
            if ($index > 0) {
                $stroke($centre, $y - self::ROW + self::BOX_HEIGHT, $centre, $y);
            }
            $box($person, $x, $y, $rgb, $person === $spouse);
        }

        return [$centre, self::ROW * \count($line) + self::BOX_HEIGHT];
    }
}
