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
use c975L\GenealogyBundle\Entity\Person;

// Reads what a person, a family or a media of a GEDCOM holds into details the history compares, from the file alone and not from the database, so that a bundle reading more of the same file never passes for a change of the tree
class DetailReader
{
    // The records the history follows
    public const array RECORDS = ['INDI', 'FAM', 'OBJE'];

    // What a long note is cut to, the history telling that it changed rather than keeping every version of it
    private const int NOTE_LENGTH = 300;

    // The details of a record: its names or couple, parents, events with their notes, media, sources and notes, the transcription alone for a media
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    public static function of(GedcomNode $record, array $records): array
    {
        $notes = self::notes($record, $records);
        if ('OBJE' === $record->tag) {
            return self::text(HistoryEntry::TRANSCRIPTION, $notes);
        }

        $family = 'FAM' === $record->tag;
        $parents = $records['FAM'][$record->first('FAMC')?->pointer() ?? ''] ?? null;

        return [
            ...($family ? self::couple('spouses', $record, $records) : self::text('name', self::name($record))),
            ...(null !== $parents ? self::couple('parents', $parents, $records) : []),
            ...($family ? [] : self::otherNames($record)),
            ...self::events($record, $family ? RecordMapper::FAMILY_EVENTS : RecordMapper::PERSON_EVENTS, $records),
            ...self::media($record, $records),
            ...self::sources($record, $records),
            ...self::text('note', $notes),
        ];
    }

    // The name of a person, the couple of a family, as the history tells the record itself
    /** @param array<string, array<string, GedcomNode>> $records */
    public static function label(GedcomNode $record, array $records): string
    {
        if ('FAM' !== $record->tag) {
            return self::name($record);
        }

        return implode(' × ', array_map(self::name(...), self::spouses($record, $records)));
    }

    // The day a record or a part of it was created: CREA as GEDCOM 7 writes it on a record, _CREA anywhere else
    public static function created(GedcomNode $node): ?\DateTimeImmutable
    {
        return self::day($node->first('CREA') ?? $node->first('_CREA'));
    }

    // The day a record was last changed
    public static function changed(GedcomNode $node): ?\DateTimeImmutable
    {
        return self::day($node->first('CHAN'));
    }

    // The day a CREA or a CHAN holds, null for one incomplete or yet to come
    private static function day(?GedcomNode $node): ?\DateTimeImmutable
    {
        $date = GedcomDate::parse($node?->valueOf('DATE'));
        if (null === $date || !$date->isComplete()) {
            return null;
        }
        $day = new \DateTimeImmutable((string) $date->sortKey());

        return $day <= new \DateTimeImmutable('today') ? $day : null;
    }

    // A text on its own or that of an event, told by its tag, nothing when it is empty
    /** @return list<RecordDetail> */
    private static function text(string $kind, string $text, ?string $detail = null): array
    {
        return '' !== $text ? [new RecordDetail($kind, $detail, [mb_strimwidth($text, 0, self::NOTE_LENGTH, '…')], $text)] : [];
    }

    // The given names then the surname in capitals
    private static function name(GedcomNode $person): string
    {
        [$givenNames, $surname] = RecordMapper::name($person->first('NAME'));

        return trim($givenNames . ' ' . mb_strtoupper($surname));
    }

    // The other names of a person, written as the first one
    /** @return list<RecordDetail> */
    private static function otherNames(GedcomNode $person): array
    {
        return array_merge(...array_map(static fn (array $name): array => self::text(HistoryEntry::OTHER_NAME, Person::writtenName($name['givenNames'], $name['surname'])), RecordMapper::otherNames($person)));
    }

    // The couple of a family, told apart by the ids of its spouses: a name corrected is the history of that person alone
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    private static function couple(string $kind, GedcomNode $family, array $records): array
    {
        $spouses = self::spouses($family, $records);

        return [] !== $spouses ? [new RecordDetail($kind, null, [self::label($family, $records)], implode('|', array_keys($spouses)))] : [];
    }

    // The husband then the wife of a family the file holds, by id
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return array<string, GedcomNode>
     */
    private static function spouses(GedcomNode $family, array $records): array
    {
        $spouses = [];
        foreach ([$family->first('HUSB'), $family->first('WIFE')] as $spouse) {
            $xref = $spouse?->pointer();
            if (null !== $xref && isset($records['INDI'][$xref])) {
                $spouses[$xref] = $records['INDI'][$xref];
            }
        }

        return $spouses;
    }

    // The events the import keeps, each with its value, date, place and address as written, its notes told apart
    /**
     * @param list<string>                             $kinds
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    private static function events(GedcomNode $record, array $kinds, array $records): array
    {
        $details = [];
        foreach ($record->children as $event) {
            if (RecordMapper::isKept($event, $kinds)) {
                $address = $event->first('ADDR');
                $value = [(string) RecordMapper::eventValue($event), (string) $event->valueOf('DATE'), $event->valueOf('PLAC') ?? (string) $address?->valueOf('CITY'), (string) RecordMapper::eventAddress($event)];
                $details[] = new RecordDetail(HistoryEntry::EVENT, $event->tag, $value, implode('|', $value), self::created($event));
                array_push($details, ...self::text(HistoryEntry::EVENT_NOTE, self::notes($event, $records), $event->tag));
            }
        }

        return $details;
    }

    // The media the record points to, wherever in it, each by its id: a title corrected is no new document
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    private static function media(GedcomNode $record, array $records): array
    {
        $details = [];
        foreach (RecordMapper::pointed($record, 'OBJE', $records['OBJE'] ?? []) as $media) {
            $file = $media->first('FILE');
            $title = $media->valueOf('TITL') ?? $file?->valueOf('TITL') ?? basename(str_replace('\\', '/', $file->value ?? ''));
            $details[] = new RecordDetail(HistoryEntry::MEDIA, $media->xref, [$title], '', self::created($media));
        }

        return $details;
    }

    // The sources the record and its events cite, a same page cited twice told once
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return list<RecordDetail>
     */
    private static function sources(GedcomNode $record, array $records): array
    {
        $details = [];
        foreach ([$record, ...$record->children] as $node) {
            foreach ($node->all('SOUR') as $citation) {
                $source = $records['SOUR'][$citation->pointer() ?? ''] ?? null;
                if (null !== $source) {
                    $page = (string) $citation->valueOf('PAGE');
                    $details[$source->xref . '|' . $page] ??= new RecordDetail(HistoryEntry::SOURCE, $source->xref, [(string) $source->valueOf('TITL'), $page], $page, self::created($citation));
                }
            }
        }

        return array_values($details);
    }

    // The notes of a record or an event joined, written inline or shared
    /** @param array<string, array<string, GedcomNode>> $records */
    private static function notes(GedcomNode $record, array $records): string
    {
        $notes = array_map(static fn (GedcomNode $note): string => trim(null !== $note->pointer() ? ($records['NOTE'][$note->pointer()]->value ?? '') : $note->value), $record->all('NOTE'));

        return implode("\n\n", array_filter($notes, static fn (string $note): bool => '' !== $note));
    }
}
