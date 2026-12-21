<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The preparation request and lock, held by tree
final class PreparationRequestTest extends TestCase
{
    // A preparation running on one tree shows on that tree only
    public function testAPreparationRunsByTree(): void
    {
        $lockFactory = new LockFactory(new InMemoryStore());
        $running = new PreparationRequest(new ArrayAdapter(), $lockFactory, new TestFolders(['gedcom' => '/trees/a/gedcom']));
        $other = new PreparationRequest(new ArrayAdapter(), $lockFactory, new TestFolders(['gedcom' => '/trees/b/gedcom']));
        $lock = $running->lock();
        $lock->acquire();

        $this->assertTrue($running->isRunning());
        $this->assertFalse($other->isRunning());
        $lock->release();
    }

    // A whole preparation asked for one tree waits for that tree's run only
    public function testAPreparationIsAskedByTree(): void
    {
        $cache = new ArrayAdapter();
        $lockFactory = new LockFactory(new InMemoryStore());
        $asked = new PreparationRequest($cache, $lockFactory, new TestFolders(['gedcom' => '/trees/a/gedcom']));
        $other = new PreparationRequest($cache, $lockFactory, new TestFolders(['gedcom' => '/trees/b/gedcom']));
        $asked->ask();
        $other->take();

        $this->assertTrue($asked->isAsked());
        $this->assertFalse($other->isAsked());
    }
}
