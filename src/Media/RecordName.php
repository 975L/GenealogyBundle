<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use Symfony\Component\String\UnicodeString;

// What the name of a file tells of a record, "SampleJohn-ExampleMary-MarriageRecord-1850-2-I1-I2": the ids of its people, which civil record it is in English, French or Spanish, and its title once the people, the page and the ids are taken off
final class RecordName
{
    // What names each civil record, read in a name without accents, spaces nor capitals
    private const array KINDS = [
        'birth' => '/acte?(de)?naissance|acta(de)?nacimiento|birth(record|certificate)/',
        'baptism' => '/acte?(de)?bapteme|(acta|partida)(de)?bautismo|bapti(sm|smal)(record|certificate)/',
        'marriage' => '/(acte?|certificat)(de)?mariage|(acta|partida)(de)?matrimonio|marriage(record|certificate)/',
        'burial' => '/acte?(d|de)?(inhumation|sepulture)|(acta|partida)(de)?(entierro|sepultura)|burial(record|certificate)/',
        'death' => '/acte?(de)?deces|(acta|partida)(de)?defuncion|death(record|certificate)/',
    ];

    // The page closing a name, a month or a day of a date never taken for one
    private const string PAGE = '/(?<!\d{4})(?<!\d{4}-\d{2})-(?:recto|verso|\d{1,2})$/i';

    // The ids closing the name of a file, "I1" and "I2" for "Item-Record-I1-I2.jpg"
    /** @return list<string> */
    public static function ids(string $path): array
    {
        return 1 === preg_match('/((?:-[A-Z]\d+)+)$/', pathinfo($path, PATHINFO_FILENAME), $match) ? explode('-', substr($match[1], 1)) : [];
    }

    // What the files of one record share, its scans page after page and its PDF: their path without extension nor page
    public static function record(string $path): string
    {
        $ids = self::ids($path);
        $base = substr(TranscriptionIndex::base($path), 0, [] !== $ids ? -\strlen('-' . implode('-', $ids)) : null);

        return (string) preg_replace(self::PAGE, '', $base) . ([] !== $ids ? '-' . implode('-', $ids) : '');
    }

    // The civil record a text names, null for another document
    public static function kind(string $text): ?string
    {
        $key = self::key($text);

        return array_find_key(self::KINDS, static fn (string $pattern): bool => 1 === preg_match($pattern, $key));
    }

    // Whether a word says nothing more than the civil record it names, "MarriageRecord" and not "MultilingualBirthRecord" nor "MarriageCertificate"
    public static function isPlain(string $word): bool
    {
        $key = self::key($word);

        return !str_contains($key, 'certificat') && array_any(self::KINDS, static fn (string $pattern): bool => 1 === preg_match('/^(?:' . trim($pattern, '/') . ')$/', $key));
    }

    // The words of a record once its people, its page and its ids are taken off, each part on its own: ["Marriage record", "1850"]; a part naming someone is one starting with a name given
    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    public static function words(string $path, array $names): array
    {
        $base = basename(self::record($path));
        $ids = self::ids($path);
        $base = [] !== $ids ? substr($base, 0, -\strlen('-' . implode('-', $ids))) : $base;

        // A date kept in one part, written as day/month/year
        $base = (string) preg_replace(['/(\d{4})-(\d{2})-(\d{2})(?!\d)/', '/(\d{4})-(\d{2})(?!\d)/'], ['$3/$2/$1', '$2/$1'], $base);
        $keys = array_filter(array_map(self::key(...), $names), static fn (string $key): bool => '' !== $key);
        $parts = array_filter(explode('-', $base), static fn (string $part): bool => '' !== $part && (null !== self::kind($part) || !array_any($keys, static fn (string $key): bool => str_starts_with(self::key($part), $key))));

        return array_values(array_map(static fn (string $part): string => ucfirst((string) preg_replace_callback('/(?<=\p{Ll})\p{Lu}(?=\p{Ll})/u', static fn (array $match): string => ' ' . mb_strtolower($match[0]), str_replace('_', ' ', $part))), $parts));
    }

    // What a civil record is called by its file, from the part naming it on, the people before it left out: "Birth record · 03/05/1999"
    public static function title(string $path): ?string
    {
        $words = self::words($path, []);
        $first = array_find_key($words, static fn (string $word): bool => null !== self::kind($word));

        return null !== $first ? implode(' · ', \array_slice($words, $first)) : null;
    }

    // A text without accents, capitals nor separators
    private static function key(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', new UnicodeString($text)->ascii()->lower()->toString());
    }
}
