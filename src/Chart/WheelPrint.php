<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// What a wheel printed on A4 sheets was: the angles of its sectors, its box and its grid, kept by the next one so that their sheets fit together, and the fingerprint of each sheet
final readonly class WheelPrint
{
    /**
     * @param array<int, array{float, float}>   $spans  the first and last angle of each ancestor, by Sosa number
     * @param array{float, float, float, float} $box    the box of the wheel and its title, before the legend widens it
     * @param array<string, string>             $sheets the fingerprint of each sheet by its name, the blank ones left out
     */
    public function __construct(
        public array $spans,
        public array $box,
        public SheetGrid $grid,
        public array $sheets,
    ) {
    }

    // The print read back from what toArray() gave, through JSON or not
    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data['spans'], $data['box'], SheetGrid::fromArray($data['grid']), $data['sheets']);
    }

    // The print as an application keeps it
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['spans' => $this->spans, 'box' => $this->box, 'grid' => $this->grid->toArray(), 'sheets' => $this->sheets];
    }

    // What the next sheets take from this print, told as text: its angles, its box and its grid, not what its sheets held
    public function layoutKey(): string
    {
        return json_encode([$this->spans, $this->box, $this->grid->toArray()], \JSON_THROW_ON_ERROR);
    }

    // The names of the sheets to print again to bring a former print up to date, in the order of the grid
    /** @return list<string> */
    public function changedSince(self $former): array
    {
        $changed = [];
        foreach (array_keys($this->grid->rows) as $row) {
            foreach (array_keys($this->grid->columns) as $column) {
                $name = $this->grid->name($column, $row);
                if (($this->sheets[$name] ?? '') !== ($former->sheets[$name] ?? '')) {
                    $changed[] = $name;
                }
            }
        }

        return $changed;
    }
}
