<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\EventListener\NewsCacheListener;
use c975L\GenealogyBundle\Service\HistoryCollectionSource;
use c975L\GenealogyBundle\Service\NewsFinder;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The history of the tree handed one day an item, the latest first, the news of a day among what the imports brought, cached under the tags of both
#[RequiresPhpExtension('pdo_sqlite')]
class HistoryCollectionSourceTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    /** @return array{label: string, items: callable(?int): iterable<\c975L\UiBundle\Model\CollectionItem>, cacheTags?: string[], itemTemplate?: string} */
    private function source(): array
    {
        $sources = new HistoryCollectionSource(new TreeHistory($this->entityManager, new TagAwareAdapter(new ArrayAdapter())), new NewsFinder($this->entityManager), TestTwig::urlGenerator())->getSources();
        $this->assertSame(['genealogy.history'], array_keys($sources));

        return $sources['genealogy.history'];
    }

    public function testTheDaysAreOfferedWithTheirNews(): void
    {
        $this->entityManager->persist(new HistoryEntry(TestEntityManager::uidOf($this->entityManager, 'I3'), HistoryEntry::RECORD, 'INDI', HistoryAction::Added, null, ['item-1'], new \DateTimeImmutable('2030-01-01')));
        $this->entityManager->persist(new HistoryEntry('I998', HistoryEntry::RECORD, 'INDI', HistoryAction::Removed, ['item-2'], null, new \DateTimeImmutable('2030-01-01')));
        // Someone added then gone from the tree, named without a link
        $this->entityManager->persist(new HistoryEntry('I997', HistoryEntry::RECORD, 'INDI', HistoryAction::Added, null, ['item-5'], new \DateTimeImmutable('2030-01-01')));
        // A day known only as an upper bound, told with the one known exactly
        $this->entityManager->persist(new HistoryEntry(TestEntityManager::uidOf($this->entityManager, 'I8'), HistoryEntry::RECORD, 'INDI', HistoryAction::Added, null, ['item-6'], new \DateTimeImmutable('2030-01-01'), false));
        $this->entityManager->persist(new NewsItem()->setDate(new \DateTimeImmutable('2030-01-01'))->setContent('item-3')->setUrl('/catalog'));
        $this->entityManager->persist(new NewsItem()->setDate(new \DateTimeImmutable('2030-02-01'))->setContent('item-4'));
        $this->entityManager->flush();
        $source = $this->source();

        $this->assertSame([TreeCacheInvalidator::CACHE_TAG, NewsCacheListener::CACHE_TAG], $source['cacheTags'] ?? null);
        $items = [...$source['items'](2)];
        $this->assertSame(['2030-02-01', '2030-01-01'], array_map(static fn ($item): ?string => $item->slug, $items));
        $this->assertSame([['content' => 'item-4', 'url' => null]], $items[0]->data['news']);
        $this->assertSame([['content' => 'item-3', 'url' => '/catalog']], $items[1]->data['news']);
        $this->assertCount(3, $items[1]->data['added']);
        $this->assertSame('item-1', $items[1]->data['added'][0]['name']);
        $this->assertNotNull($items[1]->data['added'][0]['url']);
        $this->assertSame(['name' => 'item-5', 'url' => null], $items[1]->data['added'][1]);
        $this->assertSame('item-6', $items[1]->data['added'][2]['name']);
        $this->assertSame([['name' => 'item-2', 'url' => null]], $items[1]->data['removed']);
    }

    public function testTheItemTemplateRenders(): void
    {
        $html = TestTwig::create()->render('@c975LGenealogy/collection/history.html.twig', [
            'date' => new \DateTimeImmutable('2026-01-31'),
            'news' => [['content' => 'item-1', 'url' => '/catalog']],
            'added' => [['name' => 'item-2', 'url' => '/person/I1'], ['name' => 'item-3', 'url' => '/person/I2']],
            'changed' => [],
            'removed' => [['name' => 'item-4', 'url' => null]],
            'media' => 3,
        ]);

        $this->assertStringContainsString('31/01/2026', $html);
        $this->assertStringContainsString('<a href="/catalog">item-1</a>', $html);
        $this->assertStringContainsString('2 personnes ajoutées', $html);
        $this->assertStringContainsString('<a href="/person/I1">item-2</a>, <a href="/person/I2">item-3</a>', $html);
        $this->assertStringContainsString('Une personne retirée', $html);
        $this->assertStringContainsString('3 photos et documents ajoutés', $html);
        $this->assertStringNotContainsString('fiches', $html);
    }
}
