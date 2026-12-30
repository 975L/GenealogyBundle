<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The A4 sheets a chart is cut into, in millimetres of the chart: each column and row keeps its name when the grid grows, so that new sheets fit those already printed
final readonly class SheetGrid
{
    // A chart passing the grid by less than this needs no more sheets (mm)
    private const float TOLERANCE = 0.01;

    /**
     * @param list<int> $columns the columns from left to right, each by the number naming it from 0
     * @param list<int> $rows    the rows from top to bottom, each by the number naming it from 0
     */
    public function __construct(
        public float $pageWidth,
        public float $pageHeight,
        public float $tileWidth,
        public float $tileHeight,
        public float $left,
        public float $top,
        public array $columns,
        public array $rows,
    ) {
    }

    // The grid read back from what toArray() gave
    /** @param array{pageWidth: float, pageHeight: float, tileWidth: float, tileHeight: float, left: float, top: float, columns: list<int>, rows: list<int>} $data */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    // The grid as an application keeps it
    /** @return array{pageWidth: float, pageHeight: float, tileWidth: float, tileHeight: float, left: float, top: float, columns: list<int>, rows: list<int>} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    // The number of sheets
    public function count(): int
    {
        return \count($this->columns) * \count($this->rows);
    }

    // The name of the sheet at a place of the grid, "B3"
    public function name(int $column, int $row): string
    {
        return SheetPrinter::column($this->columns[$column]) . ($this->rows[$row] + 1);
    }

    // Whether the sheet at this place is the last one, which carries the QR code
    public function isLast(int $column, int $row): bool
    {
        return \count($this->columns) - 1 === $column && \count($this->rows) - 1 === $row;
    }

    // This grid with the columns and rows a chart grown past it needs, never fewer than it has
    /** @param array{float, float, float, float} $bounds */
    public function covering(array $bounds): self
    {
        [$left, $columns] = self::grown($this->left, $this->tileWidth, $this->columns, $bounds[0], $bounds[2]);
        [$top, $rows] = self::grown($this->top, $this->tileHeight, $this->rows, $bounds[1], $bounds[3]);

        return new self($this->pageWidth, $this->pageHeight, $this->tileWidth, $this->tileHeight, $left, $top, $columns, $rows);
    }

    // The start and the places of one direction, those added after the last one then before the first one taking the names following
    /**
     * @param list<int> $places
     *
     * @return array{float, list<int>}
     */
    private static function grown(float $start, float $size, array $places, float $from, float $to): array
    {
        while ($start + \count($places) * $size < $to - self::TOLERANCE) {
            $places[] = max($places) + 1;
        }
        while ($start > $from + self::TOLERANCE) {
            array_unshift($places, max($places) + 1);
            $start -= $size;
        }

        return [$start, $places];
    }
}
