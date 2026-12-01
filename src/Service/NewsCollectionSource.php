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
use c975L\GenealogyBundle\EventListener\NewsCacheListener;
use c975L\UiBundle\Contract\CollectionSourceProviderInterface;
use c975L\UiBundle\Model\CollectionItem;

// The news offered to UiBundle's "collection" block, one dated line each
class NewsCollectionSource implements CollectionSourceProviderInterface
{
    public function __construct(
        private readonly NewsFinder $newsFinder,
    ) {
    }

    public function getSources(): array
    {
        return [
            'genealogy.news' => [
                'label' => 'label.genealogy_news_collection_source',
                'count' => $this->newsFinder->count(...),
                'items' => $this->items(...),
                'cacheTags' => [NewsCacheListener::CACHE_TAG],
                'itemTemplate' => '@c975LGenealogy/collection/news.html.twig',
            ],
        ];
    }

    /** @return list<CollectionItem> */
    private function items(?int $limit): array
    {
        return array_map(static fn (NewsItem $news): CollectionItem => new CollectionItem(
            title: (string) $news->getDate()?->format('d/m/Y'),
            description: $news->getContent(),
            url: $news->getUrl(),
            slug: (string) $news->getId(),
            data: ['date' => $news->getDate()],
        ), $this->newsFinder->latest($limit));
    }
}
