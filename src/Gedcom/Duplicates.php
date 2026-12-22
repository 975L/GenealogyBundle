<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\Duplicate;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\String\u;

// The people of the tree who may be one, found after each import: the same given names and surname whatever their case and accents, a compatible sex, births and deaths at most two years apart when both are known, never a parent and their child nor two children of different couples. A human answers each pair, one person or two; the tree being a copy of the GEDCOM, one person is merged in the genealogy software, which the next import brings. Read in DQL alone, so that it runs on any database
class Duplicates
{
    // The years two births, or two deaths, of one person may be apart
    public const int YEARS_APART = 2;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Brings the pairs in line with the tree as flushed: the new ones added, those with a person gone and those unanswered and no longer alike removed, the answered ones kept
    public function detect(): void
    {
        $people = $this->people();
        $found = $this->find($people);
        foreach ($this->entityManager->getRepository(Duplicate::class)->findAll() as $duplicate) {
            // A uid moved by an answer to the import checks may have put the pair out of order
            $pair = [$duplicate->getUid(), $duplicate->getOtherUid()];
            sort($pair);
            $key = implode(' ', $pair);
            if (!isset($people[$duplicate->getUid()], $people[$duplicate->getOtherUid()]) || (null === $duplicate->getAnswer() && !isset($found[$key]))) {
                $this->entityManager->remove($duplicate);
            }
            unset($found[$key]);
        }
        foreach ($found as [$uid, $otherUid]) {
            $this->entityManager->persist(new Duplicate($uid, $otherUid));
        }
    }

    // The pairs not answered as two people, both still in the tree: those waiting for an answer first, then those to merge in the genealogy software, the latest found first
    /** @return list<array{id: int, foundAt: \DateTimeImmutable, answer: ?string, person: Person, other: Person}> */
    public function open(): array
    {
        $duplicates = $this->entityManager->createQueryBuilder()
            ->select('d')->from(Duplicate::class, 'd')
            ->where('d.answer IS NULL OR d.answer = :same')->setParameter('same', Duplicate::SAME)
            ->orderBy('d.id', \SortDirection::Descending)
            ->getQuery()->getResult();
        $uids = [];
        foreach ($duplicates as $duplicate) {
            $uids[] = $duplicate->getUid();
            $uids[] = $duplicate->getOtherUid();
        }
        $people = [];
        foreach ([] !== $uids ? $this->entityManager->getRepository(Person::class)->findBy(['uid' => array_unique($uids)]) : [] as $person) {
            $people[$person->getUid()] = $person;
        }

        $open = [];
        foreach ($duplicates as $duplicate) {
            if (isset($people[$duplicate->getUid()], $people[$duplicate->getOtherUid()])) {
                $open[] = ['id' => (int) $duplicate->getId(), 'foundAt' => $duplicate->getFoundAt(), 'answer' => $duplicate->getAnswer(), 'person' => $people[$duplicate->getUid()], 'other' => $people[$duplicate->getOtherUid()]];
            }
        }
        usort($open, static fn (array $one, array $other): int => (null !== $one['answer']) <=> (null !== $other['answer']));

        return $open;
    }

    // Answers a pair: one person, listed to be merged in the genealogy software, or two people, never asked again
    /** @throws \InvalidArgumentException when the pair is unknown or answered already, or the answer is neither */
    public function resolve(int $id, string $answer): Duplicate
    {
        $duplicate = $this->entityManager->find(Duplicate::class, $id) ?? throw new \InvalidArgumentException(sprintf('No pair #%d.', $id));
        if (!\in_array($answer, [Duplicate::SAME, Duplicate::DIFFERENT], true)) {
            throw new \InvalidArgumentException(sprintf('The answer is "%s" or "%s".', Duplicate::SAME, Duplicate::DIFFERENT));
        }
        if (null !== $duplicate->getAnswer()) {
            throw new \InvalidArgumentException('This pair is answered already.');
        }
        $duplicate->setAnswer($answer);
        $this->entityManager->flush();

        return $duplicate;
    }

    // What the pairs are read from, by uid: id, names, sex, years and parents of every person
    /** @return array<string, array{id: int, uid: string, givenNames: string, surname: string, sex: Sex, birthYear: ?int, deathYear: ?int, parents: ?int, father: ?int, mother: ?int}> */
    private function people(): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.id', 'p.uid', 'p.givenNames', 'p.surname', 'p.sex', 'p.birthYear', 'p.deathYear', 'IDENTITY(p.parentFamily) AS parents', 'IDENTITY(f.husband) AS father', 'IDENTITY(f.wife) AS mother')
            ->from(Person::class, 'p')->leftJoin('p.parentFamily', 'f')
            ->getQuery()->getArrayResult();

        // IDENTITY() comes back as the driver gives it, a string on some
        $people = [];
        foreach ($rows as $row) {
            $people[$row['uid']] = ['id' => (int) $row['id'], 'parents' => self::id($row['parents']), 'father' => self::id($row['father']), 'mother' => self::id($row['mother'])] + $row;
        }

        return $people;
    }

    // The pairs alike, by the uids of the pair, the smaller first
    /**
     * @param array<string, array{id: int, uid: string, givenNames: string, surname: string, sex: Sex, birthYear: ?int, deathYear: ?int, parents: ?int, father: ?int, mother: ?int}> $people
     *
     * @return array<string, array{string, string}>
     */
    private function find(array $people): array
    {
        $named = [];
        foreach ($people as $person) {
            $givenNames = self::normalized($person['givenNames']);
            $surname = self::normalized($person['surname']);
            if ('' !== $givenNames && '' !== $surname) {
                $named[$givenNames . '|' . $surname][] = $person;
            }
        }

        $found = [];
        foreach ($named as $namesakes) {
            foreach ($namesakes as $index => $one) {
                foreach (\array_slice($namesakes, $index + 1) as $other) {
                    if (self::alike($one, $other)) {
                        $pair = [$one['uid'], $other['uid']];
                        sort($pair);
                        $found[implode(' ', $pair)] = $pair;
                    }
                }
            }
        }

        return $found;
    }

    // Whether two namesakes may be one person
    /**
     * @param array{id: int, sex: Sex, birthYear: ?int, deathYear: ?int, parents: ?int, father: ?int, mother: ?int} $one
     * @param array{id: int, sex: Sex, birthYear: ?int, deathYear: ?int, parents: ?int, father: ?int, mother: ?int} $other
     */
    private static function alike(array $one, array $other): bool
    {
        if ($one['sex'] !== $other['sex'] && Sex::Unknown !== $one['sex'] && Sex::Unknown !== $other['sex']) {
            return false;
        }
        if (\in_array($one['id'], [$other['father'], $other['mother']], true) || \in_array($other['id'], [$one['father'], $one['mother']], true)) {
            return false;
        }
        if (null !== $one['parents'] && null !== $other['parents'] && $one['parents'] !== $other['parents']) {
            return false;
        }

        return self::near($one['birthYear'], $other['birthYear']) && self::near($one['deathYear'], $other['deathYear']);
    }

    // Whether two years may be the same date of one person, an unknown one telling nothing
    private static function near(?int $one, ?int $other): bool
    {
        return null === $one || null === $other || abs($one - $other) <= self::YEARS_APART;
    }

    // A database id read by IDENTITY(), null when there is none
    private static function id(mixed $id): ?int
    {
        return null !== $id ? (int) $id : null;
    }

    // Without case, accents nor extra spaces
    private static function normalized(string $text): string
    {
        return u($text)->ascii()->lower()->collapseWhitespace()->trim()->toString();
    }
}
