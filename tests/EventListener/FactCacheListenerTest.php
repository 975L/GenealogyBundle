<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\EventListener;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\EventListener\FactCacheListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostPersistEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// A fact written drops the facts' tag, any other entity leaves it
class FactCacheListenerTest extends TestCase
{
    public function testAFactDropsTheTag(): void
    {
        $cache = $this->createMock(TagAwareCacheInterface::class);
        $cache->expects($this->once())->method('invalidateTags')->with([FactCacheListener::CACHE_TAG]);
        $listener = new FactCacheListener($cache);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $listener->postPersist(new PostPersistEventArgs(new Fact(), $entityManager));
        $listener->postPersist(new PostPersistEventArgs(new Place('item-1'), $entityManager));
    }
}
