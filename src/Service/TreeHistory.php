<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\HistoryAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The history of the tree as the pages read it: what was added to a person, changed or removed, day after day, and the day each person joined the tree, which the cursor of the wheel and of the tree goes back in time by
class TreeHistory
{
    /** @var array<string, string>|null */
    private ?array $arrivals = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    // The history of a person and of the unions they founded, with the transcriptions of their documents, the latest day first
    /** @return list<array{day: \DateTimeImmutable, exact: bool, entries: list<HistoryEntry>}> */
    public function of(Person $person): array
    {
        $families = $this->entityManager->createQueryBuilder()
            ->select('f.xref')->from(Family::class, 'f')->where('f.husband = :person OR f.wife = :person')
            ->setParameter('person', $person)
            ->getQuery()->getSingleColumnResult();

        /** @var list<HistoryEntry> $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('h')->from(HistoryEntry::class, 'h')
            ->where('h.xref IN (:records) OR (h.kind = :transcription AND h.xref IN (:media))')
            ->setParameter('records', [$person->getXref(), ...$families])
            ->setParameter('transcription', HistoryEntry::TRANSCRIPTION)
            ->setParameter('media', $person->getMedia()->map(static fn (Media $media): string => $media->getXref())->toArray())
            ->orderBy('h.day', \SortDirection::Descending)->addOrderBy('h.exact', \SortDirection::Descending)->addOrderBy('h.id')
            ->getQuery()->getResult();

        $days = [];
        foreach ($entries as $entry) {
            $key = $entry->getDay()->format('Y-m-d') . ($entry->isExact() ? '' : '-');
            $days[$key] ??= ['day' => $entry->getDay(), 'exact' => $entry->isExact(), 'entries' => []];
            $days[$key]['entries'][] = $entry;
        }

        return array_values($days);
    }

    // The day the last of these people joined the tree, "2026-01-31", what joins them being then seen; null when the history knows the day of none of them, someone there at some unknown time being shown all along rather than at the last change of their record
    /** @param iterable<Person|null> $people */
    public function arrival(iterable $people): ?string
    {
        $this->arrivals ??= $this->cache->get('c975l_genealogy_arrivals', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);
            $rows = $this->entityManager->createQueryBuilder()
                ->select('h.xref', 'MAX(h.day) AS day')->from(HistoryEntry::class, 'h')
                ->where('h.kind = :kind AND h.action = :action AND h.exact = true')
                ->setParameter('kind', HistoryEntry::RECORD)->setParameter('action', HistoryAction::Added)
                ->groupBy('h.xref')
                ->getQuery()->getArrayResult();

            return array_column($rows, 'day', 'xref');
        });

        $latest = null;
        foreach ($people as $person) {
            $latest = max($latest, $this->arrivals[$person?->getXref() ?? ''] ?? null);
        }

        return $latest;
    }
}
