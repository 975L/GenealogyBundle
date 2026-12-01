<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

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
}
