<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\NewsItem;
use Doctrine\ORM\EntityManagerInterface;

// The news, as the pages and the tools list them: the latest first, those of one day in the order they were written
class NewsFinder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<NewsItem> */
    public function latest(?int $limit = null, int $offset = 0): array
    {
        return $this->entityManager->getRepository(NewsItem::class)->findBy([], ['date' => \SortDirection::Descending, 'id' => \SortDirection::Descending], $limit, $offset);
    }

    public function count(): int
    {
        return $this->entityManager->getRepository(NewsItem::class)->count([]);
    }
}
