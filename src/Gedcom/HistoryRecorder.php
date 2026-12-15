<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Enum\HistoryAction;
use Doctrine\ORM\EntityManagerInterface;

// Writes the history of the tree as it is imported: what the file holds that the former one did not, what it changed and what it left out. The first time, everything already there is told as added the day the software created it, or before the day it was last changed when the file does not say
class HistoryRecorder
{
    // What is told of a record the day it arrives beside its arrival: its name, parents and notes come with it
    private const array ARRIVING = [HistoryEntry::EVENT, HistoryEntry::MEDIA, HistoryEntry::SOURCE];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Whether nothing was ever recorded, an unchanged file being then read anyway
    public function isEmpty(): bool
    {
        return 0 === $this->entityManager->getRepository(HistoryEntry::class)->count();
    }

    // Persists what an import changes, flushed with it: $former being the records of the file imported before, null when it is gone, and $since the day it was
    /**
     * @param array<string, array<string, GedcomNode>>      $records
     * @param array<string, array<string, GedcomNode>>|null $former
     */
    public function record(array $records, ?array $former, ?\DateTimeImmutable $since): void
    {
        $entries = $this->isEmpty() ? self::initial($former ?? $records) : [];
        if (null !== $former) {
            $entries = [...$entries, ...self::compare($former, $records, $since)];
        }
        foreach ($entries as $entry) {
            $this->entityManager->persist($entry);
        }
        $this->settle($records, $entries);
    }

    // The history of a tree met for the first time: its people and families with their events, media and sources
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<HistoryEntry>
     */
    public static function initial(array $records): array
    {
        $entries = [];
        foreach (['INDI', 'FAM'] as $type) {
            foreach ($records[$type] ?? [] as $xref => $record) {
                $arrived = DetailReader::created($record);
                $changed = DetailReader::changed($record);
                $latest = max($changed ?? new \DateTimeImmutable('today'), $arrived);
                // A record never changed since the day it was created held everything that very day
                $whole = null !== $arrived && null !== $changed && $changed <= $arrived;
                foreach (self::arriving($record, $records) as $detail) {
                    // A photo scanned before its person was written joined them that day at the earliest
                    $day = null !== $detail->created ? max($detail->created, $arrived ?? $detail->created) : null;
                    $entries[] = self::entry((string) $xref, HistoryAction::Added, null, $detail, $day ?? $latest, null !== $day || $whole);
                }
            }
        }

        return $entries;
    }

    // What changed from a file to the next, record after record
    /**
     * @param array<string, array<string, GedcomNode>> $former
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<HistoryEntry>
     */
    public static function compare(array $former, array $records, ?\DateTimeImmutable $since): array
    {
        $today = new \DateTimeImmutable('today');
        $since = $since?->setTime(0, 0);
        $entries = [];
        foreach (DetailReader::RECORDS as $type) {
            foreach (($former[$type] ?? []) + ($records[$type] ?? []) as $xref => $unused) {
                foreach (self::changes($former[$type][$xref] ?? null, $records[$type][$xref] ?? null, $former, $records) as [$old, $new]) {
                    $action = match (null) {
                        $old => HistoryAction::Added,
                        $new => HistoryAction::Removed,
                        default => HistoryAction::Changed,
                    };

                    // Something created before the former import only joined the record since
                    $created = HistoryAction::Added === $action ? $new?->created : null;
                    $entries[] = self::entry((string) $xref, $action, $old, $new, null !== $created && (null === $since || $created >= $since) ? $created : $today);
                }
            }
        }

        return $entries;
    }

    // The pairs of details that differ between two versions of a record, one side null for what is added or removed
    /**
     * @param array<string, array<string, GedcomNode>> $former
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<array{?RecordDetail, ?RecordDetail}>
     */
    private static function changes(?GedcomNode $old, ?GedcomNode $new, array $former, array $records): array
    {
        $record = $new ?? $old;
        if (null === $record || ((null === $old || null === $new) && 'OBJE' === $record->tag)) {
            return [];
        }
        if (null === $new) {
            return [[self::arrival($record, $former), null]];
        }
        if (null === $old) {
            return array_map(static fn (RecordDetail $detail): array => [null, $detail], self::arriving($new, $records));
        }

        $before = self::grouped(DetailReader::of($old, $former));
        $after = self::grouped(DetailReader::of($new, $records));
        $pairs = [];
        foreach (array_keys($before + $after) as $group) {
            $pairs = [...$pairs, ...self::pairs($before[$group] ?? [], $after[$group] ?? [])];
        }

        return $pairs;
    }

    // The details of one group left once those found on both sides are set aside, then paired in their order: a date of death corrected is one change, not a death removed and another added
    /**
     * @param list<RecordDetail> $before
     * @param list<RecordDetail> $after
     *
     * @return list<array{?RecordDetail, ?RecordDetail}>
     */
    private static function pairs(array $before, array $after): array
    {
        foreach ($before as $index => $old) {
            foreach ($after as $position => $new) {
                if ($old->compared === $new->compared) {
                    unset($before[$index], $after[$position]);

                    break;
                }
            }
        }

        return array_map(null, array_pad(array_values($before), \count($after), null), array_pad(array_values($after), \count($before), null));
    }

    // The details by what pairs them from a file to the next
    /**
     * @param list<RecordDetail> $details
     *
     * @return array<string, list<RecordDetail>>
     */
    private static function grouped(array $details): array
    {
        $groups = [];
        foreach ($details as $detail) {
            $groups[$detail->group()][] = $detail;
        }

        return $groups;
    }

    // A record and what is told with its arrival
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    private static function arriving(GedcomNode $record, array $records): array
    {
        return [self::arrival($record, $records), ...array_values(array_filter(DetailReader::of($record, $records), static fn (RecordDetail $detail): bool => \in_array($detail->kind, self::ARRIVING, true)))];
    }

    // The record itself, as the history tells its coming or leaving
    /** @param array<string, array<string, GedcomNode>> $records */
    private static function arrival(GedcomNode $record, array $records): RecordDetail
    {
        return new RecordDetail(HistoryEntry::RECORD, $record->tag, [DetailReader::label($record, $records)], '', DetailReader::created($record));
    }

    // The entry telling a detail added, changed or removed
    private static function entry(string $xref, HistoryAction $action, ?RecordDetail $old, ?RecordDetail $new, \DateTimeImmutable $day, bool $exact = true): HistoryEntry
    {
        $detail = $new ?? $old ?? throw new \LogicException('A history entry tells of something.');

        return new HistoryEntry($xref, $detail->kind, $detail->detail, $action, $old?->value, $new?->value, $day, $exact);
    }

    // The days still unknown set to those this file tells, when it was exported with more than the former one, and the first arrival of a record moved back to the creation the file tells when it is earlier
    /**
     * @param array<string, array<string, GedcomNode>> $records
     * @param list<HistoryEntry>                       $entries the ones not flushed yet
     */
    private function settle(array $records, array $entries): void
    {
        $days = [];
        $arrivals = [];
        foreach (['INDI', 'FAM'] as $type) {
            foreach ($records[$type] ?? [] as $xref => $record) {
                $arrived = DetailReader::created($record);
                if (null !== $arrived) {
                    $arrivals[(string) $xref] = $arrived;
                }
                foreach (self::arriving($record, $records) as $detail) {
                    if (null !== $detail->created) {
                        $days[RecordDetail::key((string) $xref, $detail->kind, $detail->detail, $detail->value)] = max($detail->created, $arrived ?? $detail->created);
                    }
                }
            }
        }
        if ([] === $days) {
            return;
        }

        foreach ([...$entries, ...$this->entityManager->getRepository(HistoryEntry::class)->findBy(['exact' => false])] as $entry) {
            $day = $entry->isExact() ? null : $days[RecordDetail::key($entry->getXref(), $entry->getKind(), $entry->getDetail(), $entry->getNewValue() ?? [])] ?? null;
            if (null !== $day) {
                $entry->setExactDay($day);
            }
        }
        $this->backdate($arrivals, $days);
    }

    // The first arrival of each record, and of what came with it, moved back to the day the file tells it was created, when earlier: two records merged in the software that keeps the later one, its creation then read from what it holds; a record back after leaving the tree keeps the day of its return
    /**
     * @param array<string, \DateTimeImmutable> $arrivals the creation of each record
     * @param array<string, \DateTimeImmutable> $days     the creation of what came with it, by RecordDetail::key()
     */
    private function backdate(array $arrivals, array $days): void
    {
        $first = [];
        $entries = $this->entityManager->getRepository(HistoryEntry::class)->findBy(['action' => HistoryAction::Added, 'exact' => true], ['day' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending]);
        foreach ($entries as $entry) {
            $key = HistoryEntry::RECORD === $entry->getKind() ? $entry->getXref() : RecordDetail::key($entry->getXref(), $entry->getKind(), $entry->getDetail(), $entry->getNewValue() ?? []);
            $first[$key] ??= [$entry, HistoryEntry::RECORD === $entry->getKind() ? $arrivals[$entry->getXref()] ?? null : $days[$key] ?? null];
        }
        foreach ($first as [$entry, $day]) {
            if (null !== $day && $day < $entry->getDay()) {
                $entry->setExactDay($day);
            }
        }
    }
}
