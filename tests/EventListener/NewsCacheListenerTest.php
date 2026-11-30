<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\EventListener;

use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\EventListener\NewsCacheListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostPersistEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// A news written drops the news' tag, any other entity leaves it
class NewsCacheListenerTest extends TestCase
{
    public function testANewsDropsTheTag(): void
    {
        $cache = $this->createMock(TagAwareCacheInterface::class);
        $cache->expects($this->once())->method('invalidateTags')->with([NewsCacheListener::CACHE_TAG]);
        $listener = new NewsCacheListener($cache);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $listener->postPersist(new PostPersistEventArgs(new NewsItem(), $entityManager));
        $listener->postPersist(new PostPersistEventArgs(new Place('item-1'), $entityManager));
    }
}
