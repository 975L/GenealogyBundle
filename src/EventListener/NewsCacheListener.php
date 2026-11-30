<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\EventListener;

use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\UiBundle\Listener\AbstractBlockCacheInvalidationListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// A news added, written or removed drops the collection blocks listing the news
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
class NewsCacheListener extends AbstractBlockCacheInvalidationListener
{
    public const string CACHE_TAG = 'genealogy_news';

    public function __construct(
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    protected function invalidate(object $entity): void
    {
        if ($entity instanceof NewsItem) {
            $this->cache->invalidateTags([self::CACHE_TAG]);
        }
    }
}
