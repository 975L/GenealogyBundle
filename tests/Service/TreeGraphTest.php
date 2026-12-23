<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeGraph;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The whole tree as the 3D tree reads it: every person with their family as a child, every family with its couple, kept until the next import
#[RequiresPhpExtension('pdo_sqlite')]
class TreeGraphTest extends TestCase
{
    public function testEveryPersonAndFamily(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        $data = new TreeGraph($entityManager, new TagAwareAdapter(new ArrayAdapter()))->data();
        $people = array_column($data['people'], null, 7);
        $families = array_column($data['families'], null, 0);

        $this->assertSame([TestEntityManager::uidOf($entityManager, 'I1'), 'Louis', 'MARTIN', 'M'], \array_slice($people['I1'], 0, 4));
        $this->assertNotNull($people['I1'][6]);
        $family = $families[$people['I1'][6]];
        $this->assertContains($family[1], array_column($data['people'], 0));
        $this->assertContains($family[2], array_column($data['people'], 0));
        $this->assertCount(\count($people), $data['people']);
    }

    // Someone numbered otherwise is shown with the id written on their papers
    public function testTheIdOnThePapersIsShown(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        TestEntityManager::person($entityManager, 'I1')->setXref('I101');
        $entityManager->flush();

        $ids = array_column(new TreeGraph($entityManager, new TagAwareAdapter(new ArrayAdapter()))->data()['people'], 7);
        $this->assertContains('I1', $ids);
        $this->assertNotContains('I101', $ids);
    }

    // Read once, then kept until an import invalidates the tree tag
    public function testKeptUntilTheNextImport(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $graph = new TreeGraph($entityManager, $cache);
        $first = $graph->data();
        $entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setName('Changed', 'Martin');
        $entityManager->flush();

        $this->assertSame($first, $graph->data());
        $cache->invalidateTags([TreeCacheInvalidator::CACHE_TAG]);
        $this->assertSame('Changed', array_column($graph->data()['people'], 1, 7)['I1']);
        $this->assertSame('MARTIN', array_column($graph->data()['people'], 2, 7)['I1']);
    }
}
