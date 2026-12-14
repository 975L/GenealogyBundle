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
use Symfony\Component\String\UnicodeString;

// The name a document drawn by the site is handed over under: whose it is, what it is, then the id, last so that a folder of them keeps its alphabetical order
final class DocumentName
{
    // "SampleJohn-Roue-I1.pdf", its A4 sheets "SampleJohn-Roue-A4-I1.pdf"
    public static function of(string $kind, Person $person): string
    {
        return self::join([self::person($person), implode('-', array_map(ucfirst(...), explode('-', $kind))), $person->getXref()]) . '.pdf';
    }

    // The zip of every document of a person, "SampleJohn-Documents-I1.zip"
    public static function archive(Person $person): string
    {
        return self::join([self::person($person), 'Documents', $person->getXref()]) . '.zip';
    }

    // The drawing of a union, "SampleJohn-ExampleMary-Implexe-F1.pdf"
    public static function union(Family $family): string
    {
        return self::join([...array_map(self::person(...), array_values(array_filter([$family->getHusband(), $family->getWife()]))), ucfirst(ChartStore::IMPLEX), $family->getXref()]) . '.pdf';
    }

    // A surname then the given names without accents, spaces nor hyphens, "SampleJohnPaul"
    private static function person(Person $person): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', new UnicodeString($person->getSurname() . ' ' . $person->getGivenNames())->ascii()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(static fn (string $word): string => ucfirst(strtolower($word)), $words));
    }

    // The parts joined, the name of someone unknown left out, and what an id may hold that a file name may not
    /** @param list<string> $parts */
    private static function join(array $parts): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', implode('-', array_filter($parts, static fn (string $part): bool => '' !== $part)));
    }
}
