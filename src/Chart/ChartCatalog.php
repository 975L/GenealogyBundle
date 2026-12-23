<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The charts of a person worth drawing, a tree holding the person alone and the implexes of someone without a parent being left out, and whether each needs A4 sheets; worked out for every chart at once, the tree loaded once, and kept until the next import or drawing version, the only things the charts change with
class ChartCatalog
{
    public function __construct(
        private readonly WheelPdf $wheelPdf,
        private readonly TreePdf $treePdf,
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    // Each chart of a person (the cover sheet, ChartStore::CHARTS, then the implexes, the first and the last never on sheets): whether it needs A4 sheets, null for a chart not worth drawing; nothing for someone the tree does not hold
    /** @return array<string, ?bool> */
    public function of(Person $person): array
    {
        return $this->cache->get('c975l_genealogy_person_charts_' . ChartStore::VERSION . '_' . $person->getXref(), function (ItemInterface $item) use ($person): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);
            $tree = FamilyTree::load($this->entityManager, true);
            $root = $tree->get($person->getXref());
            if (null === $root) {
                return [];
            }

            $parents = null !== $root->getFather() || null !== $root->getMother();
            $children = [] !== $tree->children($root);
            $charts = [ChartStore::COVER_SHEET => false, ChartStore::WHEEL => $this->wheelPdf->needsSheets($root)];
            foreach ([TreeLayout::ANCESTORS => $parents, TreeLayout::DESCENDANTS => $children, TreeLayout::HOURGLASS => $parents && $children] as $kind => $shown) {
                $charts[$kind] = $shown ? $this->treePdf->needsSheets($kind, $root, $tree) : null;
            }
            $charts[ChartStore::IMPLEXES] = $parents ? false : null;

            return $charts;
        });
    }

    // Whether a chart of a person is worth drawing
    public function shown(Person $person, string $chart): bool
    {
        return null !== ($this->of($person)[$chart] ?? null);
    }

    // Whether a chart of a person needs A4 sheets, holding on one page otherwise
    public function needsSheets(Person $person, string $chart): bool
    {
        return $this->of($person)[$chart] ?? false;
    }
}
