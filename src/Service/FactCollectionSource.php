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
use c975L\GenealogyBundle\EventListener\FactCacheListener;
use c975L\UiBundle\Contract\CollectionSourceProviderInterface;
use c975L\UiBundle\Model\CollectionItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// The facts offered to UiBundle's "collection" block: whole for a members' page, cut down to their date for a public one, since what a fact says is what the site asks a password before showing
class FactCollectionSource implements CollectionSourceProviderInterface
{
    public function __construct(
        private readonly FactFinder $factFinder,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function getSources(): array
    {
        return [
            'genealogy.facts' => [
                'label' => 'label.genealogy_facts_collection_source',
                'count' => $this->factFinder->count(...),
                'items' => $this->items(...),
                'cacheTags' => [FactCacheListener::CACHE_TAG],
                'itemTemplate' => '@c975LGenealogy/collection/fact.html.twig',
            ],
            'genealogy.facts_latest' => [
                'label' => 'label.genealogy_facts_latest_collection_source',
                'count' => $this->factFinder->count(...),
                'items' => $this->items(...),
                'cacheTags' => [FactCacheListener::CACHE_TAG],
                'itemTemplate' => '@c975LGenealogy/collection/fact_date.html.twig',
            ],
        ];
    }

    /** @return list<CollectionItem> */
    private function items(?int $limit): array
    {
        return array_map(fn (Fact $fact): CollectionItem => new CollectionItem(
            title: (string) $fact->getPerson(),
            description: $fact->getContent(),
            url: null !== $fact->getXref() ? $this->urlGenerator->generate('genealogy_person', ['xref' => $fact->getXref()]) : null,
            slug: (string) $fact->getId(),
            data: ['date' => $fact->getDate(), 'xref' => $fact->getXref(), 'relationship' => $fact->getRelationship()],
        ), $this->factFinder->latest($limit));
    }
}
