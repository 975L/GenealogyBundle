<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\EventListener\FactCacheListener;
use c975L\GenealogyBundle\Service\FactCollectionSource;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// Both sources hand the same facts, cached under one tag, the person's sheet as their link
#[RequiresPhpExtension('pdo_sqlite')]
class FactCollectionSourceTest extends BookTestCase
{
    public function testTheFactsAreOfferedToTheCollectionBlock(): void
    {
        $this->entityManager->persist(new Fact()->setDate(new \DateTimeImmutable('2026-06-01'))->setPerson('Henri MARTIN')->setUid($this->uid('I8'))->setContent('item-1')->setRelationship('item-2'));
        $this->entityManager->flush();
        $sources = new FactCollectionSource(new FactFinder($this->entityManager), TestTwig::urlGenerator())->getSources();

        $this->assertSame(['genealogy.facts', 'genealogy.facts_latest'], array_keys($sources));
        $this->assertSame([FactCacheListener::CACHE_TAG], $sources['genealogy.facts_latest']['cacheTags'] ?? null);
        $item = [...$sources['genealogy.facts']['items'](1)][0];
        $this->assertSame('Henri MARTIN', $item->title);
        $this->assertSame('/genealogy_person/' . $this->uid('I8'), $item->url);
        $this->assertSame('item-2', $item->data['relationship']);
        $this->assertSame(2, $sources['genealogy.facts']['count']());
    }

    public function testTheItemTemplatesRender(): void
    {
        $twig = TestTwig::create();
        $date = new \DateTimeImmutable('2026-01-31');

        $this->assertStringContainsString('<a href="/genealogy_person/I8">Henri MARTIN</a>', $twig->render('@c975LGenealogy/collection/fact.html.twig', ['date' => $date, 'url' => '/genealogy_person/I8', 'title' => 'Henri MARTIN', 'content' => 'item-1', 'relationship' => 'item-2']));
        $this->assertStringContainsString('31 janvier 2026', $twig->render('@c975LGenealogy/collection/fact_date.html.twig', ['date' => $date]));
    }
}
