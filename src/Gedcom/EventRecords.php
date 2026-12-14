<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Media\RecordName;

// Ties the civil records of the tree to the events they tell, as citations without a source: those the genealogy software attaches to the event itself, then those whose file names the record and ends with the ids of its people ("SampleJohn-BirthRecord-I1.jpg"), wherever the software attaches them
final class EventRecords
{
    // The events each civil record is tied to, the first one the person or the couple has
    private const array EVENTS = [
        'birth' => ['BIRT'],
        'baptism' => ['CHR', 'BAPM', 'BIRT'],
        'marriage' => ['MARR'],
        'death' => ['DEAT'],
        'burial' => ['BURI', 'CREM', 'DEAT'],
    ];

    // The civil records of the tree by kind, with the ids their file ends with
    /** @var array<string, list<array{media: Media, ids: list<string>}>> */
    private array $named = [];

    /** @param array<string, Media> $media */
    public function __construct(
        private readonly array $media,
    ) {
        foreach ($media as $item) {
            $kind = self::kind($item);
            $ids = RecordName::ids($item->getPath());
            if (null !== $kind && [] !== $ids) {
                $this->named[$kind][] = ['media' => $item, 'ids' => $ids];
            }
        }
    }

    // Ties their records to the events of a person or a couple, $xrefs being their ids, none for a couple with a spouse unknown; $attached gives the media written under each event, by its rank
    /**
     * @param list<Event>             $events
     * @param array<int, list<Media>> $attached
     * @param list<string>            $xrefs
     */
    public function tie(array $events, array $attached, array $xrefs): void
    {
        foreach ($events as $rank => $event) {
            $attached[$rank] = array_values(array_filter($attached[$rank] ?? [], static fn (Media $item): bool => null !== self::kind($item)));
        }
        foreach ([] !== $xrefs ? self::EVENTS : [] as $kind => $kinds) {
            $rank = self::rank($events, $kinds);
            if (null !== $rank) {
                $found = array_filter($this->named[$kind] ?? [], static fn (array $record): bool => [] === array_diff($xrefs, $record['ids']));
                array_push($attached[$rank], ...array_column($found, 'media'));
            }
        }
        foreach ($events as $rank => $event) {
            $this->cite($event, $attached[$rank], $xrefs);
        }
    }

    // Adds the records an event does not cite yet, each once whatever its pages and files, then puts first the record of this very event and of these very people, which its tick leads to
    /**
     * @param list<Media>  $records
     * @param list<string> $xrefs
     */
    private function cite(Event $event, array $records, array $xrefs): void
    {
        $citations = $event->getCitations();
        $known = [];
        foreach ($citations as $citation) {
            $cited = $this->media[$citation['media'] ?? ''] ?? null;
            if (null !== $cited) {
                $known[RecordName::record($cited->getPath())] = true;
            }
        }
        foreach ($records as $record) {
            $name = RecordName::record($record->getPath());
            if (!isset($known[$name])) {
                $known[$name] = true;
                $citations[] = ['source' => '', 'page' => RecordName::title($record->getPath()), 'note' => null, 'quality' => null, 'scan' => true, 'media' => $record->getXref()];
            }
        }
        usort($citations, fn (array $one, array $other): int => $this->distance($event, $one['media'] ?? null, $xrefs) <=> $this->distance($event, $other['media'] ?? null, $xrefs));
        $event->setCitations($citations);
    }

    // How far a scan stands from an event: its own record naming its people, its own record naming nobody, anything else
    /** @param list<string> $xrefs */
    private function distance(Event $event, ?string $xref, array $xrefs): int
    {
        $media = $this->media[$xref ?? ''] ?? null;
        $kind = null !== $media ? self::kind($media) : null;
        if (null === $media || null === $kind || !\in_array($event->getKind(), self::EVENTS[$kind], true)) {
            return 2;
        }
        $ids = RecordName::ids($media->getPath());

        return match (true) {
            [] === $ids => 1,
            [] !== $xrefs && [] === array_diff($xrefs, $ids) => 0,
            default => 2,
        };
    }

    // The rank of the event a record is tied to, the kinds tried in their order, null when there is none
    /**
     * @param list<Event>  $events
     * @param list<string> $kinds
     */
    private static function rank(array $events, array $kinds): ?int
    {
        foreach ($kinds as $kind) {
            $rank = array_find_key($events, static fn (Event $event): bool => $kind === $event->getKind());
            if (null !== $rank) {
                return $rank;
            }
        }

        return null;
    }

    // The civil record a file is by its name, null for another document
    private static function kind(Media $media): ?string
    {
        return RecordName::kind(basename($media->getPath()));
    }
}
