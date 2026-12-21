<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Media\TreeFoldersInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

// A whole preparation asked for without a new import, as "c975l:genealogy:prepare --all" does by hand: kept in the cache for the next scheduled run, which takes it once it holds the lock, so that one asked while a preparation runs waits for the next; and the lock telling a preparation is running
class PreparationRequest
{
    private const string CACHE_KEY = 'c975l_genealogy_preparation_asked';

    // The lock of a preparation, two hours being longer than any first one lasts
    private const string LOCK = 'c975l-genealogy-prepare';

    private const int LOCK_TTL = 7200;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LockFactory $lockFactory,
        private readonly TreeFoldersInterface $treeFolders,
    ) {
    }

    // Asks the next scheduled preparation to draw everything again
    public function ask(): void
    {
        $this->cache->delete($this->cacheKey());
        $this->cache->get($this->cacheKey(), static fn (ItemInterface $item): bool => true);
    }

    // Whether a whole preparation is waiting for the next run
    public function isAsked(): bool
    {
        return $this->cache->get($this->cacheKey(), static fn (ItemInterface $item): bool => false);
    }

    // The request taken by the preparation starting it, one asked from then on waiting for the next run
    public function take(): void
    {
        $this->cache->delete($this->cacheKey());
    }

    // The lock a preparation of the tree being read holds while it runs
    public function lock(): LockInterface
    {
        return $this->lockFactory->createLock(TreeLock::key(self::LOCK, $this->treeFolders), self::LOCK_TTL);
    }

    // Whether a preparation is running now
    public function isRunning(): bool
    {
        $lock = $this->lock();
        if (!$lock->acquire()) {
            return true;
        }
        $lock->release();

        return false;
    }

    // The key of the request of the tree being read
    private function cacheKey(): string
    {
        return TreeLock::key(self::CACHE_KEY, $this->treeFolders);
    }
}
