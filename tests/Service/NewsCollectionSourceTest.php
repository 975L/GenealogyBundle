<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\EventListener\NewsCacheListener;
use c975L\GenealogyBundle\Service\NewsCollectionSource;
use c975L\GenealogyBundle\Service\NewsFinder;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The news handed the latest first, cached under their tag, each drawn as one dated line
#[RequiresPhpExtension('pdo_sqlite')]
class NewsCollectionSourceTest extends BookTestCase
{
    public function testTheNewsAreOfferedLatestFirst(): void
    {
        $this->entityManager->persist(new NewsItem()->setDate(new \DateTimeImmutable('2026-01-01'))->setContent('item-1'));
        $this->entityManager->persist(new NewsItem()->setDate(new \DateTimeImmutable('2026-06-01'))->setContent('item-2')->setUrl('/catalog'));
        $this->entityManager->flush();
        $sources = new NewsCollectionSource(new NewsFinder($this->entityManager))->getSources();

        $this->assertSame(['genealogy.news'], array_keys($sources));
        $this->assertSame([NewsCacheListener::CACHE_TAG], $sources['genealogy.news']['cacheTags'] ?? null);
        $items = [...$sources['genealogy.news']['items'](1)];
        $this->assertCount(1, $items);
        $this->assertSame('item-2', $items[0]->description);
        $this->assertSame('/catalog', $items[0]->url);
        $this->assertSame(2, $sources['genealogy.news']['count']());
    }

    public function testTheItemTemplateRenders(): void
    {
        $html = TestTwig::create()->render('@c975LGenealogy/collection/news.html.twig', ['date' => new \DateTimeImmutable('2026-01-31'), 'url' => '/catalog', 'content' => 'item-1']);

        $this->assertStringContainsString('31/01/2026', $html);
        $this->assertStringContainsString('<a href="/catalog">item-1</a>', $html);
    }
}
