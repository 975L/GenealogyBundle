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
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The history of the tree as the pages read it: what was added to a person, changed or removed, day after day, the same for the whole tree, and the day each person joined the tree, which the cursor of the wheel and of the tree goes back in time by
class TreeHistory implements TreeStateInterface
{
    // The most ids a query of names is given at once
    private const int NAMES_BATCH = 500;

    /** @var array<string, string>|null */
    private ?array $arrivals = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    // Forgets the arrivals read, for another tree read within the same process
    public function reset(): void
    {
        $this->arrivals = null;
    }

    // The history of a person and of the unions they founded, with the transcriptions of their documents, the latest day first, a line read twice the same day told once, a day known exactly and one known as an upper bound told under their date alone
    /** @return list<array{day: \DateTimeImmutable, exact: bool, entries: list<HistoryEntry>}> */
    public function of(Person $person): array
    {
        $families = $this->entityManager->createQueryBuilder()
            ->select('f.uid')->from(Family::class, 'f')->where('f.husband = :person OR f.wife = :person')
            ->setParameter('person', $person)
            ->getQuery()->getSingleColumnResult();

        /** @var list<HistoryEntry> $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('h')->from(HistoryEntry::class, 'h')
            ->where('h.uid IN (:records) OR (h.kind = :transcription AND h.uid IN (:media))')
            ->setParameter('records', [$person->getUid(), ...$families])
            ->setParameter('transcription', HistoryEntry::TRANSCRIPTION)
            ->setParameter('media', $person->getMedia()->map(static fn (Media $media): string => $media->getXref())->toArray())
            ->orderBy('h.day', \SortDirection::Descending)->addOrderBy('h.exact', \SortDirection::Descending)->addOrderBy('h.id')
            ->getQuery()->getResult();

        $days = [];
        foreach ($entries as $entry) {
            $key = $entry->getDay()->format('Y-m-d');
            $days[$key] ??= ['day' => $entry->getDay(), 'exact' => $entry->isExact(), 'entries' => []];
            // A line read twice the same day, the scan and the PDF of one act or a document of the person and of their union, told once
            $days[$key]['entries'][json_encode([$entry->getAction()->value, $entry->getKind(), 'event' === $entry->getKind() ? $entry->getDetail() : null, $entry->getOldValue(), $entry->getNewValue()])] ??= $entry;
        }

        return array_values(array_map(static fn (array $day): array => [...$day, 'entries' => array_values($day['entries'])], $days));
    }

    // The paths of the documents these days of a history added, changed or transcribed, by their id, those still in the tree
    /**
     * @param list<array{entries: list<HistoryEntry>}> $days
     *
     * @return array<string, string>
     */
    public function documents(array $days): array
    {
        $xrefs = [];
        foreach ($days as $day) {
            foreach ($day['entries'] as $entry) {
                if (HistoryEntry::MEDIA === $entry->getKind() || HistoryEntry::TRANSCRIPTION === $entry->getKind()) {
                    $xrefs[] = HistoryEntry::MEDIA === $entry->getKind() ? (string) $entry->getDetail() : $entry->getUid();
                }
            }
        }
        if ([] === $xrefs) {
            return [];
        }

        /** @var list<array{xref: string, path: string}> $media */
        $media = $this->entityManager->createQueryBuilder()
            ->select('m.xref', 'm.path')->from(Media::class, 'm')->where('m.xref IN (:xrefs)')
            ->setParameter('xrefs', array_values(array_unique($xrefs)))
            ->getQuery()->getArrayResult();

        return array_column($media, 'path', 'xref');
    }

    // The history of the whole tree, the latest day first: the people added, those whose sheet or unions changed and those removed, each by their id and name, the ids of those added still in the tree, and the photos and documents added; $limit days at most
    /** @return list<array{day: \DateTimeImmutable, exact: bool, added: array<string, string>, present: list<string>, changed: array<string, string>, removed: array<string, string>, media: int}> */
    public function days(?int $limit = null): array
    {
        $query = $this->entries()->addSelect('h.day', 'h.exact')
            ->orderBy('h.day', \SortDirection::Descending)->addOrderBy('h.exact', \SortDirection::Descending)->addOrderBy('h.id');
        $since = null !== $limit ? $this->since($limit) : null;
        if (null !== $since) {
            $query->andWhere('h.day >= :since')->setParameter('since', $since, Types::DATE_IMMUTABLE);
        }
        /** @var list<array{uid: string, kind: string, detail: ?string, action: HistoryAction, oldValue: ?list<string>, newValue: ?list<string>, day: \DateTimeImmutable, exact: bool}> $entries */
        $entries = $query->getQuery()->getArrayResult();
        $spouses = $this->spouses($since);

        $days = [];
        foreach ($entries as $entry) {
            $key = self::dayKey($entry['day'], $entry['exact']);
            $days[$key] ??= ['day' => $entry['day'], 'exact' => $entry['exact'], 'added' => [], 'changed' => [], 'removed' => [], 'media' => []];
            self::count($days[$key], $entry, $spouses);
        }

        // A day telling nothing of the people nor of their documents, as a media record arriving alone, left out
        $days = array_filter($days, static fn (array $day): bool => [] !== $day['added'] || [] !== $day['removed'] || [] !== $day['changed'] || [] !== $day['media']);
        $days = \array_slice(array_values($days), 0, $limit);
        $names = $this->names(array_merge([], ...array_map(static fn (array $day): array => [...array_keys($day['changed']), ...array_keys($day['added'])], $days)));

        return array_map(static fn (array $day): array => [
            'day' => $day['day'],
            'exact' => $day['exact'],
            'added' => $day['added'],
            'present' => array_map(strval(...), array_keys(array_intersect_key($day['added'], $names))),
            'removed' => $day['removed'],
            'changed' => array_intersect_key($names, array_diff_key($day['changed'], $day['added'], $day['removed'])),
            'media' => \count($day['media']),
        ], $days);
    }

    // The entries of the history as the columns count() reads, the transcriptions left out: an import writes too many of them to be read as entities
    private function entries(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('h.uid', 'h.kind', 'h.detail', 'h.action', 'h.oldValue', 'h.newValue')->from(HistoryEntry::class, 'h')
            ->where('h.kind != :transcription')->setParameter('transcription', HistoryEntry::TRANSCRIPTION);
    }

    // The earliest of the latest $limit days of the history, so that the older entries are not read
    private function since(int $limit): ?\DateTimeImmutable
    {
        $days = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT h.day')->from(HistoryEntry::class, 'h')
            ->where('h.kind != :transcription')->setParameter('transcription', HistoryEntry::TRANSCRIPTION)
            ->orderBy('h.day', \SortDirection::Descending)
            ->setMaxResults(max(1, $limit))
            ->getQuery()->getSingleColumnResult();
        $since = end($days);

        return false !== $since ? new \DateTimeImmutable($since instanceof \DateTimeInterface ? $since->format('Y-m-d') : (string) $since) : null;
    }

    // An entry counted in its day: a person arriving or leaving by the name it was written with, a photo or a document added once, anything else changing the sheet of its person, or of both spouses for a union, a union or a media record arriving or leaving being no person
    /**
     * @param array{day: \DateTimeImmutable, exact: bool, added: array<string, string>, changed: array<string, true>, removed: array<string, string>, media: array<string, true>} $day
     * @param array{uid: string, kind: string, detail: ?string, action: HistoryAction, oldValue: ?list<string>, newValue: ?list<string>, ...}                                     $entry
     * @param array<string, list<string>>                                                                                                                                         $spouses
     */
    private static function count(array &$day, array $entry, array $spouses): void
    {
        $uid = $entry['uid'];
        $person = !isset($spouses[$uid]) && !(HistoryEntry::RECORD === $entry['kind'] && \in_array($entry['detail'], ['FAM', 'OBJE'], true));
        if ($person && HistoryEntry::RECORD === $entry['kind'] && HistoryAction::Changed !== $entry['action']) {
            $added = HistoryAction::Added === $entry['action'];
            $day[$added ? 'added' : 'removed'][$uid] = (string) (($added ? $entry['newValue'] : $entry['oldValue'])[0] ?? $uid);

            return;
        }
        if (HistoryEntry::MEDIA === $entry['kind'] && HistoryAction::Added === $entry['action']) {
            $day['media'][(string) $entry['detail']] = true;
        }
        foreach ($person ? [$uid] : $spouses[$uid] ?? [] as $changed) {
            $day['changed'][$changed] = true;
        }
    }

    // The spouses of the unions the history tells of since that day and after that entry, by the union's id
    /** @return array<string, list<string>> */
    private function spouses(?\DateTimeImmutable $since, int $after = 0): array
    {
        $told = $this->entityManager->createQueryBuilder()
            ->select('t.uid')->from(HistoryEntry::class, 't')->where('t.kind != :transcription AND t.id > :after');
        if (null !== $since) {
            $told->andWhere('t.day >= :since');
        }
        $query = $this->entityManager->createQueryBuilder()
            ->select('f.uid', 'h.uid AS husband', 'w.uid AS wife')->from(Family::class, 'f')
            ->leftJoin('f.husband', 'h')->leftJoin('f.wife', 'w')
            ->where('f.uid IN (' . $told->getDQL() . ')')
            ->setParameter('transcription', HistoryEntry::TRANSCRIPTION)
            ->setParameter('after', $after);
        if (null !== $since) {
            $query->setParameter('since', $since, Types::DATE_IMMUTABLE);
        }

        $spouses = [];
        foreach ($query->getQuery()->getArrayResult() as $row) {
            $spouses[$row['uid']] = array_values(array_filter([$row['husband'], $row['wife']]));
        }

        return $spouses;
    }

    // The names of the people of these uids still in the tree, those gone left out, read by batches so that no list of ids grows with the tree
    /**
     * @param list<string> $uids
     *
     * @return array<string, string>
     */
    private function names(array $uids): array
    {
        $names = [];
        foreach (array_chunk(array_values(array_unique(array_map(strval(...), $uids))), self::NAMES_BATCH) as $batch) {
            $rows = $this->entityManager->createQueryBuilder()
                ->select('p.uid', 'p.givenNames', 'p.surname')->from(Person::class, 'p')->where('p.uid IN (:uids)')
                ->setParameter('uids', $batch)
                ->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $names[$row['uid']] = Person::writtenName($row['givenNames'], $row['surname']);
            }
        }

        return $names;
    }

    // The id of the latest entry of the history, 0 while it is empty: what an import about to run is compared to by changedAfter()
    public function lastEntry(): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('MAX(h.id)')->from(HistoryEntry::class, 'h')
            ->getQuery()->getSingleScalarResult();
    }

    // The people added to the tree, or whose sheet or unions changed, by the entries written after that one, by their uid: those removed and those who only lost a photo or a document left out, a spouse told of by a change of their union
    /** @return list<string> */
    public function changedAfter(int $after): array
    {
        /** @var list<array{uid: string, kind: string, detail: ?string, action: HistoryAction, oldValue: ?list<string>, newValue: ?list<string>}> $entries */
        $entries = $this->entries()
            ->andWhere('h.id > :after')->setParameter('after', $after)
            ->andWhere('h.kind != :media OR h.action != :removed')->setParameter('media', HistoryEntry::MEDIA)->setParameter('removed', HistoryAction::Removed)
            ->getQuery()->getArrayResult();
        $spouses = $this->spouses(null, $after);

        $day = ['day' => new \DateTimeImmutable('today'), 'exact' => true, 'added' => [], 'changed' => [], 'removed' => [], 'media' => []];
        foreach ($entries as $entry) {
            self::count($day, $entry, $spouses);
        }

        return array_map(strval(...), array_keys($day['added'] + array_diff_key($day['changed'], $day['removed'])));
    }

    // The day the last of these people joined the tree, "2026-01-31", what joins them being then seen; null when the history knows the day of none of them, someone there at some unknown time being shown all along rather than at the last change of their record
    /** @param iterable<Person|null> $people */
    public function arrival(iterable $people): ?string
    {
        $this->arrivals ??= $this->cache->get('c975l_genealogy_arrivals', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return $this->arrivalDays();
        });

        $latest = null;
        foreach ($people as $person) {
            $latest = max($latest, $this->arrivals[$person?->getUid() ?? ''] ?? null);
        }

        return $latest;
    }

    // The day each record last joined the tree, "2026-01-31" by its id, read from the database rather than the cache, for an import still writing it
    /** @return array<string, string> */
    public function arrivalDays(): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('h.uid', 'MAX(h.day) AS day')->from(HistoryEntry::class, 'h')
            ->where('h.kind = :kind AND h.action = :action AND h.exact = true')
            ->setParameter('kind', HistoryEntry::RECORD)->setParameter('action', HistoryAction::Added)
            ->groupBy('h.uid')
            ->getQuery()->getArrayResult();

        return array_column($rows, 'day', 'uid');
    }

    // The key of a day of a history, "2026-01-31", followed by "-" when it is only the latest it may have been
    public static function dayKey(\DateTimeImmutable $day, bool $exact): string
    {
        return $day->format('Y-m-d') . ($exact ? '' : '-');
    }
}
