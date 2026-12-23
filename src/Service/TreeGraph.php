<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The whole tree as the 3D tree draws it, read in two queries and kept until the next import: every person (id, given names, surname, sex, years, family they are a child of) and every family (id, husband, wife)
class TreeGraph
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    // The people as [uid, given names, surname in capitals, sex, birth year, death year, parent family, id in the file], the families as [uid, husband, wife]
    /** @return array{people: list<array{string, string, string, string, ?int, ?int, ?string, string}>, families: list<array{string, ?string, ?string}>} */
    public function data(): array
    {
        return $this->cache->get('c975l_genealogy_tree_graph', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return ['people' => $this->people(), 'families' => $this->families()];
        });
    }

    // Every person in one query, with the family of their parents
    /** @return list<array{string, string, string, string, ?int, ?int, ?string, string}> */
    private function people(): array
    {
        /** @var list<array{uid: string, xref: string, reference: ?string, givenNames: string, surname: string, sex: \c975L\GenealogyBundle\Enum\Sex, birthYear: ?int, deathYear: ?int, family: ?string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.uid', 'p.xref', 'p.reference', 'p.givenNames', 'p.surname', 'p.sex', 'p.birthYear', 'p.deathYear', 'f.uid AS family')
            ->from(Person::class, 'p')
            ->leftJoin('p.parentFamily', 'f')
            ->orderBy('p.xref')
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            $row['uid'],
            $row['givenNames'],
            mb_strtoupper($row['surname']),
            $row['sex']->value,
            $row['birthYear'],
            $row['deathYear'],
            $row['family'],
            $row['reference'] ?? $row['xref'],
        ], $rows);
    }

    // Every family in one query, with its husband and wife
    /** @return list<array{string, ?string, ?string}> */
    private function families(): array
    {
        /** @var list<array{uid: string, husband: ?string, wife: ?string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('f.uid', 'h.uid AS husband', 'w.uid AS wife')
            ->from(Family::class, 'f')
            ->leftJoin('f.husband', 'h')
            ->leftJoin('f.wife', 'w')
            ->orderBy('f.xref')
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [$row['uid'], $row['husband'], $row['wife']], $rows);
    }
}
