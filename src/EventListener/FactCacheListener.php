<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\EventListener;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\UiBundle\Listener\AbstractBlockCacheInvalidationListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// A fact added, written or removed drops what shows the facts: the collection blocks of their sources and the sheets of the people
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
class FactCacheListener extends AbstractBlockCacheInvalidationListener
{
    public const string CACHE_TAG = 'genealogy_facts';

    public function __construct(
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    protected function invalidate(object $entity): void
    {
        if ($entity instanceof Fact) {
            $this->cache->invalidateTags([self::CACHE_TAG]);
        }
    }
}
