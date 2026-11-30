<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// The facts, as the pages show them: the latest first, those of a person, those of a member's ancestors
class FactFinder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<Fact> */
    public function latest(?int $limit = null, int $offset = 0): array
    {
        return $this->entityManager->getRepository(Fact::class)->findBy([], ['date' => \SortDirection::Descending, 'id' => \SortDirection::Descending], $limit, $offset);
    }

    public function count(): int
    {
        return $this->entityManager->getRepository(Fact::class)->count([]);
    }

    /** @return list<Fact> */
    public function of(Person $person): array
    {
        return $this->entityManager->getRepository(Fact::class)->findBy(['xref' => $person->getXref()], ['date' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending]);
    }

    // The facts of a person's ancestors, the person included, the nearest generation first, each with the Sosa number and generation of whom it is about
    /** @return list<array{fact: Fact, ancestor: Person, number: int, generation: int}> */
    public function ofAncestors(Person $person, FamilyTree $tree): array
    {
        $numbers = [];
        foreach ($tree->ancestors($person) as $number => $ancestor) {
            $numbers[$ancestor->getXref()] ??= ['number' => $number, 'ancestor' => $ancestor];
        }

        $found = [];
        foreach ($this->latest() as $fact) {
            $known = $numbers[(string) $fact->getXref()] ?? null;
            if (null !== $known) {
                $found[] = ['fact' => $fact, 'ancestor' => $known['ancestor'], 'number' => $known['number'], 'generation' => (int) floor(log($known['number'], 2)) + 1];
            }
        }
        usort($found, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $found;
    }
}
