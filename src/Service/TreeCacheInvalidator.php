<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The tag every cached fragment of the tree carries, dropped once an import has changed it: the import writes in bulk, past any listener
class TreeCacheInvalidator
{
    public const string CACHE_TAG = 'genealogy_tree';

    public function __construct(
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    public function invalidate(): void
    {
        $this->cache->invalidateTags([self::CACHE_TAG]);
    }
}
