<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Chart\ImplexCurve;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;
use Twig\Markup;

// The printable book of a person, as HTML: their full sheet, their descendants and ancestors told generation after generation
class BookBuilder
{
    // How many generations the two accounts go down and up, as genealogy reports usually stop
    public const int GENERATIONS = 7;

    // Stands for the day the book is drawn, put in by BookStore once the fingerprint is taken: the same tree drawn another day is the same book
    public const string CREATED_ON = '{{genealogy-book-created-on}}';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookNarrator $narrator,
        private readonly ThumbnailStore $thumbnailStore,
        private readonly Environment $twig,
        private readonly BookCover $bookCover,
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

        return $this->twig->render('@c975LGenealogy/book/book.html.twig', [
            ...$this->coverContext($person),
            'unions' => $this->unions($person, $tree),
            'media' => $this->media($person),
            'descendants' => $this->descendants($person, $tree),
            'ancestors' => $this->ancestors($ancestors, $tree),
            ...$this->implexes($ancestors),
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

    // The media of the person, each with its thumbnail when one can be drawn
    /** @return list<array{title: string, thumbnail: ?string}> */
    private function media(Person $person): array
    {
        $media = [];
        foreach ($person->getMedia() as $item) {
            $thumbnail = $this->thumbnailStore->get($item->getPath(), ThumbnailStore::FOR_BOOK);
            $media[] = ['title' => (string) $item, 'thumbnail' => null !== $thumbnail ? basename($thumbnail) : null];
        }

        return $media;
    }

    // The descendants, generation after generation, each numbered once in the order they are met and followed by their children
    /** @return list<list<array{number: int, person: Person, life: string, children: list<Person>}>> */
    private function descendants(Person $person, FamilyTree $tree): array
    {
        $numbers = [spl_object_id($person) => 1];
        $generations = [];
        $generation = [$person];
        for ($level = 1; $level <= self::GENERATIONS && [] !== $generation; ++$level) {
            $entries = [];
            $next = [];
            foreach ($generation as $member) {
                $children = [];
                foreach ($tree->children($member) as $child) {
                    $numbers[spl_object_id($child)] ??= \count($numbers) + 1;
                    $children[] = $child;
                    $next[spl_object_id($child)] = $child;
                }
                $entries[] = ['number' => $numbers[spl_object_id($member)], 'person' => $member, 'life' => $this->narrator->life($member, $tree, $level > 1), 'children' => $children];
            }
            $generations[] = $entries;
            $generation = array_values($next);
        }

        return $generations;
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
            $level = (int) floor(log($number, 2)) + 1;
            if ($level > self::GENERATIONS) {
                break;
            }

            $children = 1 !== $number && 1 === $number % 2 ? array_values($ancestors[intdiv($number, 2)]->getParentFamily()?->getChildren()->toArray() ?? []) : [];
            $generations[$level][] = ['number' => $number, 'person' => $ancestor, 'life' => $this->narrator->life($ancestor, $tree, false), 'children' => $children];
        }

        return $generations;
    }

    // How far the ancestors fold onto themselves over every generation known, beyond those the book writes out, and their curve as a picture, which WeasyPrint and Dompdf both draw
    /**
     * @param array<int, Person> $ancestors
     *
     * @return array{implexes: array<string, mixed>, curve: string}
     */
    private function implexes(array $ancestors): array
    {
        $implexes = AncestorImplexes::count($ancestors);
        $svg = $this->twig->render('@c975LGenealogy/lineage/_implex_curve.svg.twig', ['curve' => ImplexCurve::of($implexes['generations'], 960, 380)]);

        return ['implexes' => $implexes, 'curve' => 'data:image/svg+xml;base64,' . base64_encode($svg)];
    }

    // When the tree was last imported, null before any import
    private function importedAt(): ?\DateTimeImmutable
    {
        return $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['importedAt' => \SortDirection::Descending])?->getImportedAt();
    }
}
