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
use c975L\GenealogyBundle\Media\DrawingFolders;
use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Translation\TranslatorInterface;

// The name a document drawn by the site is handed over under: whose it is, what it is in the reader's language, then the id, last so that a folder of them keeps its alphabetical order
class DocumentName
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    // "SampleJohn-Wheel-I1.pdf" in English, "SampleJohn-Roue-I1.pdf" in French, its A4 sheets "SampleJohn-Wheel-A4-I1.pdf"
    public function of(string $kind, Person $person): string
    {
        return $this->titled(DrawingFolders::of($kind), $person);
    }

    // A document kept in a sub-folder of its own, "SampleJohn-Book-I1.pdf" for the folder "book", its A4 sheets "SampleJohn-Book-A4-I1.pdf" for the folder "book-a4"
    public function titled(string $folder, Person $person): string
    {
        $sheets = str_ends_with($folder, ChartStore::SHEETS);
        $title = $this->title($sheets ? substr($folder, 0, -\strlen(ChartStore::SHEETS)) : $folder);

        return self::join([self::person($person), $title . ($sheets ? '-A4' : ''), $person->getReference()]) . '.pdf';
    }

    // The zip of every document of a person, "SampleJohn-Documents-I1.zip"
    public function archive(Person $person): string
    {
        return self::join([self::person($person), $this->title('documents'), $person->getReference()]) . '.zip';
    }

    // The drawing of a union, "SampleJohn-ExampleMary-Implex-F1.pdf"
    public function union(Family $family): string
    {
        return self::join([...array_map(self::person(...), array_values(array_filter([$family->getHusband(), $family->getWife()]))), $this->title(DrawingFolders::of(ChartStore::IMPLEX)), $family->getXref()]) . '.pdf';
    }

    // What a document is, in the reader's language
    private function title(string $name): string
    {
        return self::words($this->translator->trans('chart.file_' . str_replace('-', '_', $name), [], 'genealogy'));
    }

    // A surname then the given names without accents, spaces nor hyphens, "SampleJohnPaul"
    private static function person(Person $person): string
    {
        return self::words($person->getSurname() . ' ' . $person->getGivenNames());
    }

    // The words of a text stuck together, a capital to each, without accents
    private static function words(string $text): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', new UnicodeString($text)->ascii()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(static fn (string $word): string => ucfirst(strtolower($word)), $words));
    }

    // The parts joined, the name of someone unknown left out, and what an id may hold that a file name may not
    /** @param list<string> $parts */
    private static function join(array $parts): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', implode('-', array_filter($parts, static fn (string $part): bool => '' !== $part)));
    }
}
