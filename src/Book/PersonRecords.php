<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\RecordName;
use c975L\GenealogyBundle\Service\EventActs;

// What is held of a person on paper or on disk: their civil records, the documents beside them, their photos, and the civil records still missing. A file whose name ends with ids is theirs alone, whoever else the tree attaches it to (the birth of a child attached to the father)
/**
 * @phpstan-type Union array{spouse: ?Person, family: Family}
 * @phpstan-type Entry array{kind: ?string, title: string, details: list<string>, event: ?Event, people: list<Person>, keeper: ?Person, url: string, paths: list<string>, photo: bool}
 * @phpstan-type Missing array{kind: string, spouse: ?Person}
 */
class PersonRecords
{
    // The record each event is written in, its own first then the one standing for it
    public const array EVENTS = ['birth' => ['BIRT'], 'baptism' => ['CHR', 'BAPM'], 'marriage' => ['MARR'], 'death' => ['DEAT'], 'burial' => ['BURI', 'CREM']];

    // The records proving a birth, a marriage and a death
    private const array PROOFS = ['birth' => ['birth', 'baptism'], 'marriage' => ['marriage'], 'death' => ['death', 'burial']];

    public function __construct(
        private readonly BookDocuments $bookDocuments,
        private readonly EventActs $eventActs,
    ) {
    }

    // The records in the order of their dates, then the other documents, the photos apart, and the civil records no file proves
    /** @return array{records: list<Entry>, documents: list<Entry>, photos: list<Entry>, missing: list<Missing>} */
    public function of(Person $person, FamilyTree $tree): array
    {
        $unions = $tree->unions($person);
        $entries = $this->entries($person, $unions, $tree);
        $records = array_values(array_filter($entries, static fn (array $entry): bool => null !== $entry['kind']));
        usort($records, static fn (array $one, array $other): int => [$one['event']?->getDateSort() ?? '9999', $one['title']] <=> [$other['event']?->getDateSort() ?? '9999', $other['title']]);

        return [
            'records' => $records,
            'documents' => array_values(array_filter($entries, static fn (array $entry): bool => null === $entry['kind'] && !$entry['photo'])),
            'photos' => array_values(array_filter($entries, static fn (array $entry): bool => null === $entry['kind'] && $entry['photo'])),
            'missing' => self::missing($person, $unions, $records),
        ];
    }

    // The files of the person gathered record by record, the page of its PDF leading to it rather than that of a scan
    /**
     * @param list<Union> $unions
     *
     * @return list<Entry>
     */
    private function entries(Person $person, array $unions, FamilyTree $tree): array
    {
        $cited = self::cited($person, $unions);
        $files = [];
        foreach ($this->bookDocuments->allMedia($person, array_column($unions, 'family')) as $media) {
            $people = self::people($media, $tree);
            if ('' !== $media->getPath() && ([] === $people || \in_array($person, $people, true))) {
                $files[RecordName::record($media->getPath())][] = $media;
            }
        }

        return array_values(array_map(fn (array $group): array => $this->entry($person, $unions, $group, self::people($group[0], $tree), $cited), $files));
    }

    // One record: which it is, the event it proves, the others it names and whose page it is kept with, the first one named
    /**
     * @param list<Union>                 $unions
     * @param non-empty-list<Media>       $group
     * @param list<Person>                $people
     * @param array<string, list<string>> $cited
     *
     * @return Entry
     */
    private function entry(Person $person, array $unions, array $group, array $people, array $cited): array
    {
        $media = array_find($group, static fn (Media $item): bool => 'pdf' === $item->getExtension()) ?? $group[0];
        $title = (string) $media->getTitle();

        // A title written by hand is kept as it is, the name of the file read otherwise
        $words = str_contains(trim($title), ' ') ? [$title] : RecordName::words($media->getPath(), array_merge([], ...array_map(static fn (Person $one): array => [$one->getSurname(), '' !== $one->getSurname() ? '' : $one->getFirstName()], [] !== $people ? $people : [$person])));
        $kind = RecordName::kind(implode(' ', $words)) ?? self::citedKind($words, array_merge([], ...array_map(static fn (Media $item): array => $cited[$item->getXref()] ?? [], $group)));
        $others = array_values(array_filter($people, static fn (Person $one): bool => $one !== $person));

        return [
            'kind' => $kind,
            'title' => $words[0] ?? pathinfo($media->getPath(), PATHINFO_FILENAME),
            'details' => null !== $kind ? array_values(array_filter($words, static fn (string $word): bool => !RecordName::isPlain($word))) : \array_slice($words, 1),
            'event' => null !== $kind ? self::event($person, $unions, $kind, $others) : null,
            'people' => $others,
            'keeper' => [] !== $people && $person !== $people[0] ? $people[0] : null,
            'url' => $this->eventActs->address($media->getPath(), true),
            'paths' => array_map(static fn (Media $item): string => $item->getPath(), $group),
            'photo' => !array_any($group, static fn (Media $item): bool => 'pdf' === $item->getExtension() || isset($cited[$item->getXref()])),
        ];
    }

    // The people of the tree the name of a file ends with, none for a file naming nobody
    /** @return list<Person> */
    private static function people(Media $media, FamilyTree $tree): array
    {
        return array_values(array_filter(array_map($tree->get(...), RecordName::ids($media->getPath()))));
    }

    // The civil records each scan is cited for, by the id of the media
    /**
     * @param list<Union> $unions
     *
     * @return array<string, list<string>>
     */
    private static function cited(Person $person, array $unions): array
    {
        $cited = [];
        foreach ([$person, ...array_column($unions, 'family')] as $record) {
            foreach ($record->getEvents() as $event) {
                $kind = array_find_key(self::EVENTS, static fn (array $kinds): bool => \in_array($event->getKind(), $kinds, true));
                foreach ($event->getCitations() as $citation) {
                    if (\is_string($citation['media'] ?? null)) {
                        $cited[$citation['media']][] = $kind ?? '';
                    }
                }
            }
        }

        return $cited;
    }

    // The civil record a file telling nothing by its name ("scan-12") stands for, the only one it is cited for
    /**
     * @param list<string> $words
     * @param list<string> $cited
     */
    private static function citedKind(array $words, array $cited): ?string
    {
        $cited = array_values(array_unique($cited));

        return 1 === \count($cited) && '' !== $cited[0] && !array_any($words, static fn (string $word): bool => 1 === preg_match('/\p{L}{5}/u', $word)) ? $cited[0] : null;
    }

    // The event a record proves, a marriage being the one with the spouse it names, or the only one
    /**
     * @param list<Union>  $unions
     * @param list<Person> $others
     */
    private static function event(Person $person, array $unions, string $kind, array $others): ?Event
    {
        if ('marriage' !== $kind) {
            return EventActs::event($person, self::EVENTS[$kind]);
        }
        $union = array_find($unions, static fn (array $union): bool => \in_array($union['spouse'], $others, true)) ?? (1 === \count($unions) ? $unions[0] : null);

        return null !== $union ? EventActs::event($union['family'], self::EVENTS[$kind]) : null;
    }

    // The civil records no file proves: the birth, every marriage of the tree and the death of someone deceased
    /**
     * @param list<Union> $unions
     * @param list<Entry> $records
     *
     * @return list<Missing>
     */
    private static function missing(Person $person, array $unions, array $records): array
    {
        $missing = [];
        if (!self::proven('birth', $records)) {
            $missing[] = ['kind' => 'birth', 'spouse' => null];
        }
        foreach ($unions as $union) {
            $marriages = array_filter($records, static fn (array $entry): bool => [] === $entry['people'] || \in_array($union['spouse'], $entry['people'], true));
            if (null !== $union['family']->getEvent('MARR') && !self::proven('marriage', $marriages)) {
                $missing[] = ['kind' => 'marriage', 'spouse' => $union['spouse']];
            }
        }
        if (($person->isDeceased() || null !== $person->getDeathYear()) && !self::proven('death', $records)) {
            $missing[] = ['kind' => 'death', 'spouse' => null];
        }

        return $missing;
    }

    /** @param array<Entry> $records */
    private static function proven(string $kind, array $records): bool
    {
        return array_any($records, static fn (array $entry): bool => \in_array($entry['kind'], self::PROOFS[$kind], true));
    }
}
