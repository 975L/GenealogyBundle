<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use Symfony\Component\String\UnicodeString;

// How every search of the bundle reads a query: its words, all to be found in any order, whatever their accents or case
final class SearchText
{
    // The words of a query, without accents and in lower case
    /** @return list<string> */
    public static function terms(string $query): array
    {
        return preg_split('/[^a-z0-9]+/', self::normalize($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    // Whether a text holds every word, a name written in camel case ("PallotMarcel") holding each of its parts
    /** @param list<string> $terms */
    public static function matches(string $text, array $terms): bool
    {
        $haystack = self::normalize($text);

        return [] !== $terms && array_all($terms, static fn (string $term): bool => str_contains($haystack, $term));
    }

    private static function normalize(string $text): string
    {
        return new UnicodeString($text)->ascii()->lower()->toString();
    }
}
