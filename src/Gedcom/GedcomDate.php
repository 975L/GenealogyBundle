<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// A GEDCOM date read into its parts: the first day, month and year it names, and how sure it is (about, before, after, between...), the text written in the file kept as it is
final readonly class GedcomDate
{
    // The month abbreviations of the Gregorian calendar, the only one whose months are read
    private const array MONTHS = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];

    // The qualifiers a date may open with, and the word kept for each
    public const array QUALIFIERS = ['ABT' => 'about', 'CAL' => 'calculated', 'EST' => 'estimated', 'BEF' => 'before', 'AFT' => 'after', 'BET' => 'between', 'FROM' => 'from', 'TO' => 'to', 'INT' => 'interpreted'];

    private function __construct(
        public string $raw,
        public ?int $year,
        public ?int $month,
        public ?int $day,
        public ?string $qualifier,
        public ?int $endYear = null,
    ) {
    }

    // The date a GEDCOM value names, null for an empty one
    public static function parse(?string $value): ?self
    {
        $raw = trim((string) $value);
        if ('' === $raw) {
            return null;
        }

        // A calendar escape ("@#DFRENCH R@") names months this class does not read: only its year is kept
        $text = strtoupper($raw);
        $gregorian = !str_contains($text, '@#') || str_contains($text, '@#DGREGORIAN@');
        $text = trim((string) preg_replace('/@#D[^@]*@|\(.*\)/', '', $text));

        $qualifier = null;
        $words = preg_split('/\s+/', $text) ?: [];
        if (isset(self::QUALIFIERS[$words[0] ?? ''])) {
            $qualifier = self::QUALIFIERS[array_shift($words)];
        }

        [$day, $month, $year] = self::firstDate($words, $gregorian);

        return new self($raw, $year, $month, $day, $qualifier, self::endYear($words));
    }

    // The day, month and year of the first date among the words, up to the AND or TO joining a range
    /**
     * @param list<string> $words
     *
     * @return array{?int, ?int, ?int}
     */
    private static function firstDate(array $words, bool $gregorian): array
    {
        $day = null;
        $month = null;
        $year = null;
        foreach ($words as $word) {
            if ('AND' === $word || 'TO' === $word) {
                break;
            }

            if ($gregorian && isset(self::MONTHS[$word])) {
                $month = self::MONTHS[$word];
            } elseif (1 === preg_match('/^\d{3,4}(\/\d{1,2})?$/', $word)) {
                $year = (int) $word;
            } elseif ($gregorian && 1 === preg_match('/^\d{1,2}$/', $word)) {
                $day = (int) $word;
            }
        }

        if (null === $year) {
            return [null, null, null];
        }

        // A day only stands with its month, and only when that month has it: "45 JAN 1850" keeps its month and year
        $valid = null !== $month && null !== $day && checkdate($month, $day, max(1, $year));

        return [$valid ? $day : null, $month, $year];
    }

    // The year closing a range, "BET 1850 AND 1860" or "FROM 1900 TO 1910" giving 1860 and 1910, null for a single date
    /** @param list<string> $words */
    private static function endYear(array $words): ?int
    {
        $closing = array_search('AND', $words, true);
        $closing = false !== $closing ? $closing : array_search('TO', $words, true);
        if (false === $closing) {
            return null;
        }

        foreach (\array_slice($words, (int) $closing + 1) as $word) {
            if (1 === preg_match('/^\d{3,4}(\/\d{1,2})?$/', $word)) {
                return (int) $word;
            }
        }

        return null;
    }

    // A key sorting dates in time, unknown parts at zero: "1922-12-26", "1850-00-00"
    public function sortKey(): ?string
    {
        return null !== $this->year ? sprintf('%04d-%02d-%02d', $this->year, $this->month ?? 0, $this->day ?? 0) : null;
    }

    // Whether the day and month are known, which an anniversary needs
    public function isComplete(): bool
    {
        return null !== $this->year && null !== $this->month && null !== $this->day && null === $this->qualifier;
    }
}
