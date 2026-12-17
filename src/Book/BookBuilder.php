<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;
use Twig\Markup;

// The printable book of a person, as HTML: their cover sheet, their full sheet, their descendants and ancestors told generation after generation
class BookBuilder
{
    // How many generations the two accounts go down and up, as genealogy reports usually stop
    public const int GENERATIONS = 7;

    // Stands for the day the book is drawn, put in by BookStore once the fingerprint is taken: the same tree drawn another day is the same book
    public const string CREATED_ON = '{{genealogy-book-created-on}}';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookNarrator $narrator,
        private readonly BookDocuments $bookDocuments,
        private readonly Environment $twig,
        private readonly BookCover $bookCover,
        private readonly CoverSheet $coverSheet,
    ) {
    }

    // The HTML of the book, its pictures named relative to the thumbnails folder, null when nobody has this xref
    public function html(string $xref, FamilyTree $tree): ?string
    {
        $person = $tree->get($xref);
        if (null === $person) {
            return null;
        }

        $ancestors = $tree->ancestors($person);
        $families = array_column($tree->unions($person), 'family');
        // Their events and places read now, in a few queries, rather than one by one as the narration reaches them
        $tree->loadEventsOf(self::narrated($person, $ancestors, $tree));

        return $this->twig->render('@c975LGenealogy/book/book.html.twig', [
            ...$this->coverContext($person),
            'sheet' => $this->coverSheet->context($person, $tree),
            'unions' => $this->unions($person, $tree),
            'sources' => $this->bookDocuments->sources($person, $families),
            'media' => $this->bookDocuments->media($person, $families),
            'descendants' => $this->descendants($person, $tree),
            'ancestors' => $this->ancestors($ancestors, $tree),
        ]);
    }

    // The HTML of the cover of the book alone, its first page, null when nobody has this xref
    public function cover(string $xref, FamilyTree $tree): ?string
    {
        $person = $tree->get($xref);
        if (null === $person) {
            return null;
        }

        return $this->twig->render('@c975LGenealogy/book/book.html.twig', ['coverOnly' => true, ...$this->coverContext($person)]);
    }

    // What the cover of the book shows: the person, the shared block, the day it is made and the date of the tree
    /** @return array<string, mixed> */
    private function coverContext(Person $person): array
    {
        return [
            'person' => $person,
            'name' => $this->narrator->name($person),
            'vowel' => BookNarrator::vowel($person->getFullName()),
            'cover' => new Markup($this->bookCover->html(), 'UTF-8'),
            'createdOn' => self::CREATED_ON,
            'importedAt' => $this->importedAt(),
        ];
    }

    // The unions of the person, with their children
    /** @return list<array{spouse: ?string, family: \c975L\GenealogyBundle\Entity\Family, children: list<Person>}> */
    private function unions(Person $person, FamilyTree $tree): array
    {
        return array_map(fn (array $union): array => [
            'spouse' => null !== $union['spouse'] ? $this->narrator->name($union['spouse']) : null,
            'family' => $union['family'],
            'children' => array_values($union['family']->getChildren()->toArray()),
        ], $tree->unions($person));
    }

    // The descendants, generation after generation, each numbered once in the order they are met and followed by their children
    /** @return list<list<array{number: int, person: Person, life: string, children: list<Person>}>> */
    private function descendants(Person $person, FamilyTree $tree): array
    {
        $numbers = [spl_object_id($person) => 1];
        $generations = [];
        foreach (self::descendantGenerations($person, $tree) as $index => $generation) {
            $entries = [];
            foreach ($generation as $member) {
                $children = $tree->children($member);
                foreach ($children as $child) {
                    $numbers[spl_object_id($child)] ??= \count($numbers) + 1;
                }
                $entries[] = ['number' => $numbers[spl_object_id($member)], 'person' => $member, 'life' => $this->narrator->life($member, $tree, $index > 0), 'children' => $children];
            }
            $generations[] = $entries;
        }

        return $generations;
    }

    // The person then their descendants, one list per generation over the generations the book covers, each met once
    /** @return list<list<Person>> */
    private static function descendantGenerations(Person $person, FamilyTree $tree): array
    {
        $generations = [];
        $generation = [$person];
        for ($level = 1; $level <= self::GENERATIONS && [] !== $generation; ++$level) {
            $generations[] = $generation;
            $next = [];
            foreach ($generation as $member) {
                foreach ($tree->children($member) as $child) {
                    $next[spl_object_id($child)] = $child;
                }
            }
            $generation = array_values($next);
        }

        return $generations;
    }

    // Everyone the book narrates, the person, their descendants and their ancestors over the generations it covers
    /**
     * @param array<int, Person> $ancestors
     *
     * @return list<Person>
     */
    private static function narrated(Person $person, array $ancestors, FamilyTree $tree): array
    {
        $people = [];
        foreach (array_merge([], ...self::descendantGenerations($person, $tree)) as $member) {
            $people[spl_object_id($member)] = $member;
        }
        foreach ($ancestors as $number => $ancestor) {
            if (AncestorTree::generation($number) > self::GENERATIONS) {
                break;
            }
            $people[spl_object_id($ancestor)] = $ancestor;
        }

        return array_values($people);
    }

    // The ancestors by Sosa number, generation after generation, a mother followed by the children of the couple
    /**
     * @param array<int, Person> $ancestors
     *
     * @return array<int, list<array{number: int, person: Person, life: string, children: list<Person>}>>
     */
    private function ancestors(array $ancestors, FamilyTree $tree): array
    {
        $generations = [];
        foreach ($ancestors as $number => $ancestor) {
            $level = AncestorTree::generation($number);
            if ($level > self::GENERATIONS) {
                break;
            }

            $children = 1 !== $number && 1 === $number % 2 ? array_values($ancestors[intdiv($number, 2)]->getParentFamily()?->getChildren()->toArray() ?? []) : [];
            $generations[$level][] = ['number' => $number, 'person' => $ancestor, 'life' => $this->narrator->life($ancestor, $tree, false), 'children' => $children];
        }

        return $generations;
    }

    // When the tree was last imported, null before any import
    private function importedAt(): ?\DateTimeImmutable
    {
        return $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['importedAt' => \SortDirection::Descending])?->getImportedAt();
    }
}
