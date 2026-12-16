<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\EventListener\NewsCacheListener;
use c975L\UiBundle\Contract\CollectionSourceProviderInterface;
use c975L\UiBundle\Model\CollectionItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// The history of the whole tree offered to UiBundle's "collection" block, one item a day, the news written that day among what the imports brought: for a members' page, as it names the people of the tree
class HistoryCollectionSource implements CollectionSourceProviderInterface
{
    public function __construct(
        private readonly TreeHistory $treeHistory,
        private readonly NewsFinder $newsFinder,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function getSources(): array
    {
        return [
            'genealogy.history' => [
                'label' => 'label.genealogy_history_collection_source',
                'items' => $this->items(...),
                'cacheTags' => [TreeCacheInvalidator::CACHE_TAG, NewsCacheListener::CACHE_TAG],
                'itemTemplate' => '@c975LGenealogy/collection/history.html.twig',
            ],
        ];
    }

    /** @return list<CollectionItem> */
    private function items(?int $limit): array
    {
        $days = [];
        foreach ($this->treeHistory->days($limit) as $day) {
            $days[TreeHistory::dayKey($day['day'], $day['exact'])] = [
                'date' => $day['day'],
                'exact' => $day['exact'],
                'news' => [],
                'added' => $this->people($day['added'], $day['present']),
                'changed' => $this->people($day['changed'], array_keys($day['changed'])),
                'removed' => $this->people($day['removed'], []),
                'media' => $day['media'],
            ];
        }
        foreach ($this->newsFinder->latest() as $news) {
            $date = $news->getDate() ?? new \DateTimeImmutable('today');
            $days[TreeHistory::dayKey($date, true)] ??= ['date' => $date, 'exact' => true, 'news' => [], 'added' => [], 'changed' => [], 'removed' => [], 'media' => 0];
            $days[TreeHistory::dayKey($date, true)]['news'][] = self::news($news);
        }
        // The latest day first, a day known exactly before the same one as an upper bound
        uksort($days, static fn (string $a, string $b): int => [substr($b, 0, 10), \strlen($a)] <=> [substr($a, 0, 10), \strlen($b)]);
        $days = \array_slice($days, 0, $limit, true);

        return array_map(static fn (string $key, array $day): CollectionItem => new CollectionItem(
            title: $day['date']->format('d/m/Y'),
            slug: $key,
            data: $day,
        ), array_map(strval(...), array_keys($days)), array_values($days));
    }

    // People named, linked to their sheet when they are still in the tree
    /**
     * @param array<string, string> $names
     * @param list<int|string>      $present the ids of those still in the tree
     *
     * @return list<array{name: string, url: ?string}>
     */
    private function people(array $names, array $present): array
    {
        $present = array_flip(array_map(strval(...), $present));
        $people = [];
        foreach ($names as $xref => $name) {
            $people[] = ['name' => $name, 'url' => isset($present[(string) $xref]) ? $this->urlGenerator->generate('genealogy_person', ['xref' => (string) $xref]) : null];
        }

        return $people;
    }

    /** @return array{content: ?string, url: ?string} */
    private static function news(NewsItem $news): array
    {
        return ['content' => $news->getContent(), 'url' => $news->getUrl()];
    }
}
