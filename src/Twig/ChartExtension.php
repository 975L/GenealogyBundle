<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Attribute\AsTwigFunction;

// Whether the wheel of a person needs A4 sheets, its button left out when it holds on one page; kept until the next import, the wheel changing with the tree alone
class ChartExtension
{
    public function __construct(
        private readonly WheelPdf $wheelPdf,
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    #[AsTwigFunction('genealogy_wheel_needs_sheets')]
    public function needsSheets(Person $person): bool
    {
        return $this->cache->get('c975l_genealogy_wheel_sheets_' . $person->getXref(), function (ItemInterface $item) use ($person): bool {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);
            $tree = FamilyTree::load($this->entityManager)->get($person->getXref());

            return null !== $tree && $this->wheelPdf->needsSheets($tree);
        });
    }
}
