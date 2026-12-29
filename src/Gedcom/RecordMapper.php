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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Enum\Sex;
use Symfony\Component\String\UnicodeString;

// Writes one GEDCOM record onto its entity: names, the other names of a person among them, events with their place, address and notes, notes, the sources it cites, its links and associations, and the media it points to, the civil records among them tied to the event they tell (EventRecords). Only the tags below are read
class RecordMapper
{
    // Raised when the mapper reads more of a file, or the import draws more from it (FactDetector), so that the last file imported again is read anew rather than taken as unchanged
    public const int VERSION = 15;

    // The events of a life the import keeps
    public const array PERSON_EVENTS = ['BIRT', 'CHR', 'BAPM', 'CONF', 'ADOP', 'EDUC', 'GRAD', 'OCCU', 'RESI', 'CENS', 'EMIG', 'IMMI', 'NATU', 'NATI', 'RETI', 'WILL', 'PROB', 'DEAT', 'BURI', 'CREM', 'EVEN', 'FACT', 'PROP', '_MILT', '_MDCL'];

    // The events of a family the import keeps
    public const array FAMILY_EVENTS = ['ENGA', 'MARB', 'MARC', 'MARL', 'MARS', 'MARR', 'EVEN', 'CENS', 'DIVF', 'DIV', 'ANUL'];

    // The events a birth is read from, the first dated
    private const array BIRTH = ['BIRT', 'CHR', 'BAPM'];

    // The events whose TYPE names what they are, the software writing a mere caption there for the others ("Birth of ..."); Gramps writes its military service and medical events that way
    private const array TYPED_EVENTS = ['EVEN', 'FACT', '_MILT', '_MDCL'];

    // The events whose TYPE names what they are on the pages, their words told apart
    private const array NAMED_BY_TYPE = ['EVEN', 'FACT'];

    // The TYPE Gramps gives the residence of a couple, written as a custom event
    private const string RESIDENCE = 'Residence';

    // The kinds of name the pages translate, those of GEDCOM then the two written inside a name: its nickname (NICK) and the given name used every day (_RUFNAME)
    public const array NAME_TYPES = ['aka', 'birth', 'immigrant', 'maiden', 'married', 'professional', self::NICKNAME, self::USUAL];

    private const string NICKNAME = 'nickname';

    private const string USUAL = 'usual';

    // What the software writes for a name whose kind it does not know
    private const array UNTYPED = ['', 'unknown', 'other'];

    /** @var array<string, GedcomNode> */
    private array $notes = [];

    private string $mediaRoot = '';

    // The civil records of this import, read from its media once mapped
    private ?EventRecords $eventRecords = null;

    // The places by their key, the name without case nor accents the way the database compares them, so that "Paris" and "PARIS" are one place rather than a duplicate key
    /** @var array<string, Place> */
    private array $places = [];

    // The keys of the places this import met
    /** @var array<string, true> */
    private array $used = [];

    // The keys of the places whose coordinates this import set
    /** @var array<string, true> */
    private array $mapped = [];

    // Starts an import: the shared notes the records point to, the folder name a media path is kept from, the places already stored
    /**
     * @param array<string, GedcomNode> $notes
     * @param list<Place>               $places
     */
    public function start(array $notes, string $mediaRoot, array $places = []): void
    {
        $this->notes = $notes;
        $this->mediaRoot = trim($mediaRoot, '/');
        $this->eventRecords = null;
        $this->places = [];
        $this->used = [];
        $this->mapped = [];
        foreach ($places as $place) {
            $this->places[self::placeKey($place->getName())] = $place;
        }
    }

    // The places this import met, the new ones still to persist by the caller, those it found no MAP for left without coordinates as the file now has them
    /** @return list<Place> */
    public function getPlaces(): array
    {
        foreach (array_keys(array_diff_key($this->used, $this->mapped)) as $key) {
            $this->places[$key]->setCoordinates(null, null);
        }

        return array_values(array_intersect_key($this->places, $this->used));
    }

    // The places stored before this import that it no longer met, to remove
    /** @return list<Place> */
    public function getUnusedPlaces(): array
    {
        return array_values(array_filter(array_diff_key($this->places, $this->used), static fn (Place $place): bool => null !== $place->getId()));
    }

    // A media: its path, its title and its note, the transcription of a scanned record
    public function mapMedia(Media $media, GedcomNode $node): void
    {
        $file = $node->first('FILE');
        $media->setPath($this->relativePath($file->value ?? ''))
            ->setTitle(self::truncate($node->valueOf('TITL') ?? $file?->valueOf('TITL'), 255))
            ->setNote($this->noteText($node));
    }

    // A source: its title, often the address it is read at, its publication and its notes
    public function mapSource(Source $source, GedcomNode $node): void
    {
        $source->setTitle(trim((string) $node->valueOf('TITL')))
            ->setPublication(self::blank($node->valueOf('PUBL')))
            ->setNote($this->noteText($node));
    }

    // A person: name, sex, life span, events, notes, sources, links, associations and media
    /**
     * @param array<string, Family> $families
     * @param array<string, Media>  $media
     */
    public function mapPerson(Person $person, GedcomNode $node, array $families, array $media): void
    {
        [$givenNames, $surname] = self::name($node->first('NAME'));
        $events = $this->events($node, self::PERSON_EVENTS, $media, [$person->getXref()]);
        $birth = $this->dated($events, self::BIRTH);
        $death = $this->dated($events, ['DEAT', 'BURI', 'CREM']);
        $person->setName($givenNames, $surname)
            ->setOtherNames(self::otherNames($node))
            ->setFileUid($node->valueOf('_UID'))
            ->setSex(Sex::fromGedcom($node->valueOf('SEX')))
            ->replaceEvents($events)
            ->setLifeSpan($birth?->getYear(), $death?->getYear(), null !== ($node->first('DEAT') ?? $node->first('BURI') ?? $node->first('CREM')))
            ->setLifeDates($birth?->getDateKey(), $death?->getDateKey())
            ->setNotes($this->notes($node))
            ->setCitations($this->citations($node))
            ->setLinks(array_values(array_filter(array_map(static fn (GedcomNode $link): string => trim($link->value), $node->all('WWW')), static fn (string $url): bool => 1 === preg_match('#^https?://\S+$#i', $url))))
            ->setAssociations(array_values(array_filter(array_map(static fn (GedcomNode $association): ?array => null !== $association->pointer() ? ['xref' => $association->pointer(), 'relation' => self::blank($association->valueOf('RELA'))] : null, $node->all('ASSO')))))
            ->replaceMedia(self::pointed($node, 'OBJE', $media))
            ->setParentFamily(self::pointed($node, 'FAMC', $families)[0] ?? null);
    }

    // A family: its couple, its events and its media, the children being set from their own side
    /**
     * @param array<string, Person> $people
     * @param array<string, Media>  $media
     */
    public function mapFamily(Family $family, GedcomNode $node, array $people, array $media): void
    {
        $husband = self::pointed($node, 'HUSB', $people)[0] ?? null;
        $wife = self::pointed($node, 'WIFE', $people)[0] ?? null;
        $family->setSpouses($husband, $wife)
            ->setFileUid($node->valueOf('_UID'))
            ->replaceEvents($this->events($node, self::FAMILY_EVENTS, $media, null !== $husband && null !== $wife ? [$husband->getXref(), $wife->getXref()] : []))
            ->setCitations($this->citations($node))
            ->replaceMedia(self::pointed($node, 'OBJE', $media));
    }

    // The birth date a person is kept by (Person::getBirthDate()) read from their record alone, as mapPerson() finds it: the first birth, christening or baptism dated
    public static function birthDate(GedcomNode $node): ?string
    {
        foreach (self::BIRTH as $kind) {
            foreach ($node->all($kind) as $child) {
                $event = self::typed($child)->setDate(GedcomDate::parse($child->valueOf('DATE')));
                if (null !== $event->getYear() && self::isKept($child, self::PERSON_EVENTS)) {
                    return $event->getDateKey();
                }
            }
        }

        return null;
    }

    // Given names and surname, each from GIVN and SURN when the file writes it, from "Given /Surname/" otherwise
    /** @return array{string, string} */
    public static function name(?GedcomNode $name): array
    {
        if (null === $name) {
            return ['', ''];
        }

        $parts = explode('/', $name->value);

        return [$name->valueOf('GIVN') ?? trim($parts[0] . ' ' . ($parts[2] ?? '')), $name->valueOf('SURN') ?? trim($parts[1] ?? '')];
    }

    // The names of a person beside their first one, each once: the other NAME with their kind (null when the software knows none), the nickname and the everyday name of any of them; one that only repeats the first name is left out
    /** @return list<array{type: ?string, givenNames: string, surname: string}> */
    public static function otherNames(GedcomNode $person): array
    {
        $names = [];
        $known = [];
        foreach ($person->all('NAME') as $rank => $name) {
            [$givenNames, $surname] = self::name($name);
            if (0 === $rank) {
                $known[mb_strtolower(Person::writtenName($givenNames, $surname))] = true;
            } else {
                $names[] = ['type' => self::nameType($name->valueOf('TYPE')), 'givenNames' => trim($givenNames), 'surname' => trim($surname)];
            }
            foreach (['NICK' => self::NICKNAME, '_RUFNAME' => self::USUAL] as $tag => $type) {
                $names[] = ['type' => $type, 'givenNames' => trim((string) $name->valueOf($tag)), 'surname' => ''];
            }
        }

        $others = [];
        foreach ($names as $name) {
            $key = mb_strtolower(Person::writtenName($name['givenNames'], $name['surname']));
            if ('' !== $name['givenNames'] . $name['surname'] && !isset($known[$key])) {
                $known[$key] = true;
                $others[] = $name;
            }
        }

        return $others;
    }

    // The kind of a name: one of NAME_TYPES whatever its case, any other as written, null for none
    private static function nameType(?string $type): ?string
    {
        $type = trim((string) $type);
        $lower = mb_strtolower($type);

        return match (true) {
            \in_array($lower, self::UNTYPED, true) => null,
            \in_array($lower, self::NAME_TYPES, true) => $lower,
            default => $type,
        };
    }

    // The events of a record among the kinds kept, each with its date, place, value and notes, and the civil records of these people telling it
    /**
     * @param list<string>         $kinds
     * @param array<string, Media> $media
     * @param list<string>         $xrefs
     *
     * @return list<Event>
     */
    private function events(GedcomNode $node, array $kinds, array $media, array $xrefs): array
    {
        $events = [];
        $attached = [];
        foreach ($node->children as $child) {
            if (!self::isKept($child, $kinds)) {
                continue;
            }

            $events[] = self::typed($child)
                ->setDate(GedcomDate::parse($child->valueOf('DATE')))
                ->setPlace($this->place($child->first('PLAC')) ?? $this->cityPlace($child->first('ADDR')))
                ->setCitations($this->citations($child))
                ->setNotes($this->notes($child));
            $attached[] = array_values(array_filter(array_map(static fn (GedcomNode $object): ?Media => $media[$object->pointer() ?? ''] ?? null, $child->all('OBJE'))));
        }
        $this->eventRecords ??= new EventRecords($media);
        $this->eventRecords->tie($events, $attached, $xrefs);

        return $events;
    }

    // Whether an event is one of the kinds kept and tells something: a residence naming neither place, address, source nor note is left out, as is the fact whose value is the id of a person, the trace of a merge the software keeps for itself
    /** @param list<string> $kinds */
    public static function isKept(GedcomNode $event, array $kinds): bool
    {
        if (!\in_array($event->tag, $kinds, true)) {
            return false;
        }

        return match ($event->tag) {
            'FACT' => 1 !== preg_match('/^@?I\d+@?$/', trim($event->value)),
            'RESI' => null !== ($event->first('PLAC') ?? $event->first('ADDR') ?? $event->first('SOUR') ?? $event->first('NOTE')) || null !== self::eventAddress($event),
            default => true,
        };
    }

    // What an event says beside its kind: its own value, after the TYPE naming a custom event unless it repeats it, nothing for a residence, whose TYPE some software fills with the address
    public static function eventValue(GedcomNode $event): ?string
    {
        if ('RESI' === $event->tag) {
            return null;
        }

        $value = 'Y' !== trim($event->value) ? trim($event->value) : '';
        $type = \in_array($event->tag, self::TYPED_EVENTS, true) ? trim((string) $event->valueOf('TYPE')) : '';
        if ('' !== $value && '' !== $type && !str_contains(mb_strtolower($value), mb_strtolower($type))) {
            return $type . ' : ' . $value;
        }

        return self::blank($value) ?? self::blank($type);
    }

    // The first of these events that has a year, the one a date of the life is read in
    /**
     * @param list<Event>  $events
     * @param list<string> $kinds
     */
    private function dated(array $events, array $kinds): ?Event
    {
        foreach ($kinds as $kind) {
            foreach ($events as $event) {
                if ($kind === $event->getKind() && null !== $event->getYear()) {
                    return $event;
                }
            }
        }

        return null;
    }

    // The place of a PLAC line, met once whatever the number of events held there, its coordinates taken from the first MAP this import meets
    private function place(?GedcomNode $node): ?Place
    {
        $place = $this->named($node->value ?? '');
        $map = $node?->first('MAP');
        if (null !== $place && null !== $map && !isset($this->mapped[$key = self::placeKey($place->getName())])) {
            $place->setCoordinates(self::coordinate($map->valueOf('LATI')), self::coordinate($map->valueOf('LONG')));
            $this->mapped[$key] = true;
        }

        return $place;
    }

    // The place of an event that names none, read from the city and country of its address
    private function cityPlace(?GedcomNode $address): ?Place
    {
        $city = trim((string) $address?->valueOf('CITY'));

        return '' !== $city ? $this->named(implode(', ', array_filter([$city, trim((string) $address?->valueOf('CTRY'))]))) : null;
    }

    // The place of this name, met once whatever the number of events held there
    private function named(string $name): ?Place
    {
        $name = mb_substr(trim($name), 0, 255);
        if ('' === $name) {
            return null;
        }

        $key = self::placeKey($name);
        $this->places[$key] ??= new Place($name);
        $this->used[$key] = true;

        return $this->places[$key];
    }

    // An event by what it is: its kind, the TYPE naming a custom event or fact apart from its own words, and its address; a custom event typed as a residence, as Gramps writes a couple's, is a residence at the address its words give
    public static function typed(GedcomNode $event): Event
    {
        if (!\in_array($event->tag, self::NAMED_BY_TYPE, true)) {
            return new Event($event->tag)->setValue(self::eventValue($event))->setAddress(self::eventAddress($event));
        }
        $type = self::blank($event->valueOf('TYPE'));
        if (self::RESIDENCE === $type) {
            return new Event('RESI')->setAddress(self::address($event->first('ADDR')) ?? self::blank($event->value));
        }

        return new Event($event->tag)->setType($type)->setValue(self::ownValue($event, $type))->setAddress(self::eventAddress($event));
    }

    // The words of a custom event beside its type, none for the caption the software writes from the type and the names (« Civil baptism MARTIN, Jean »)
    private static function ownValue(GedcomNode $event, ?string $type): ?string
    {
        $value = self::blank($event->value);
        if (null !== $type && null !== $value && str_starts_with(mb_strtolower($value), mb_strtolower($type))) {
            return null;
        }

        return $value;
    }

    // The address of an event, the TYPE of a residence standing for the one it does not write
    public static function eventAddress(GedcomNode $event): ?string
    {
        return self::address($event->first('ADDR')) ?? ('RESI' === $event->tag ? self::blank($event->valueOf('TYPE')) : null);
    }

    // The street and postcode of an address whose city is told apart, the place then naming the city, else its lines on one
    public static function address(?GedcomNode $address): ?string
    {
        if (null === $address) {
            return null;
        }

        $lines = preg_split('/\R/', $address->value) ?: [];
        if (null !== $address->valueOf('CITY')) {
            $street = array_map(static fn (string $tag): string => (string) $address->valueOf($tag), ['ADR1', 'ADR2', 'ADR3']);
            $lines = [...('' !== implode('', $street) ? $street : [$lines[0] ?? '']), (string) $address->valueOf('POST')];
        }
        $text = implode(', ', array_filter(array_map(trim(...), $lines), static fn (string $line): bool => '' !== $line));

        return '' !== $text ? $text : null;
    }

    // A text cut to the length of its column, the import writing rows the validator never sees
    private static function truncate(?string $text, int $length): ?string
    {
        return null !== $text ? mb_substr($text, 0, $length) : null;
    }

    // A place name without case, accents nor surrounding spaces
    private static function placeKey(string $name): string
    {
        return new UnicodeString($name)->ascii()->lower()->trim()->toString();
    }

    // A GEDCOM coordinate, "N48.83" or "W1.5", as a signed number
    private static function coordinate(?string $value): ?float
    {
        if (null === $value || 1 !== preg_match('/^([NSEW])?\s*(-?\d+(?:\.\d+)?)$/i', trim($value), $matches)) {
            return null;
        }

        $number = (float) $matches[2];

        return \in_array(strtoupper($matches[1]), ['S', 'W'], true) ? -$number : $number;
    }

    // The notes of a record or an event, written inline or shared and pointed to
    /** @return list<string> */
    private function notes(GedcomNode $node): array
    {
        $notes = [];
        foreach ($node->all('NOTE') as $note) {
            $pointer = $note->pointer();
            $text = trim(null !== $pointer ? ($this->notes[$pointer]->value ?? '') : $note->value);
            if ('' !== $text) {
                $notes[] = $text;
            }
        }

        return $notes;
    }

    // The sources a record or an event cites by pointer, each with its page and note, its certainty and the id of the first scan of the record cited, the others listed apart only when there are some; a source written inline, with no record of its own, is left out
    /** @return list<array{source: string, page: ?string, note: ?string, quality: ?int, scan: bool, media: ?string, otherMedia?: list<string>}> */
    private function citations(GedcomNode $node): array
    {
        $citations = [];
        foreach ($node->all('SOUR') as $citation) {
            $pointer = $citation->pointer();
            if (null !== $pointer) {
                $media = self::pointers($citation->all('OBJE'));
                $others = \array_slice($media, 1);
                $citations[] = ['source' => $pointer, 'page' => self::blank($citation->valueOf('PAGE')), 'note' => $this->noteText($citation), 'quality' => self::quality($citation->valueOf('QUAY')), 'scan' => [] !== $citation->all('OBJE'), 'media' => $media[0] ?? null] + ([] !== $others ? ['otherMedia' => $others] : []);
            }
        }

        return $citations;
    }

    // The ids these nodes point to, each once, those pointing nowhere left out
    /**
     * @param list<GedcomNode> $nodes
     *
     * @return list<string>
     */
    private static function pointers(array $nodes): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (GedcomNode $node): ?string => $node->pointer(), $nodes), static fn (?string $pointer): bool => null !== $pointer)));
    }

    // The certainty the software gives a citation, from 0 (unreliable) to 3 (direct and primary evidence), null when it gives none or another value
    private static function quality(?string $value): ?int
    {
        $value = trim((string) $value);

        return \in_array($value, ['0', '1', '2', '3'], true) ? (int) $value : null;
    }

    // A value trimmed, null when nothing is left
    private static function blank(?string $value): ?string
    {
        $value = trim((string) $value);

        return '' !== $value ? $value : null;
    }

    // The notes of a media joined, null when it has none
    private function noteText(GedcomNode $node): ?string
    {
        $notes = $this->notes($node);

        return [] !== $notes ? implode("\n\n", $notes) : null;
    }

    // The entities this record points to through a tag, at its first level, under one of its events or under a citation of either (the scan of the record cited), each once
    /**
     * @template T of object
     *
     * @param array<string, T> $entities
     *
     * @return list<T>
     */
    public static function pointed(GedcomNode $node, string $tag, array $entities): array
    {
        $found = [];
        $parents = [];
        foreach ([$node, ...$node->children] as $parent) {
            $parents = [...$parents, $parent, ...$parent->all('SOUR')];
        }
        foreach ($parents as $parent) {
            foreach ($parent->all($tag) as $child) {
                $pointer = $child->pointer();
                if (null !== $pointer && isset($entities[$pointer])) {
                    $found[$pointer] = $entities[$pointer];
                }
            }
        }

        return array_values($found);
    }

    // A media path from the media folder on, whatever the computer it was written on
    private function relativePath(string $path): string
    {
        return self::mediaPath($path, $this->mediaRoot);
    }

    // A media path as it is kept: "/home/me/tree/Medias/Photos/a.jpg" gives "Photos/a.jpg" with "Medias"; a relative path without that folder (a GEDZIP's "Photos/a.jpg") is kept whole, an absolute one reduced to its file name; ".." never kept. Shared with the GEDZIP reader, which writes each file where its media will look for it
    public static function mediaPath(string $path, string $mediaRoot): string
    {
        $path = str_replace('\\', '/', trim($path));
        $mediaRoot = trim($mediaRoot, '/');
        $marker = '' !== $mediaRoot ? '/' . $mediaRoot . '/' : null;
        $position = null !== $marker ? strrpos('/' . $path, $marker) : false;
        $absolute = str_starts_with($path, '/') || 1 === preg_match('#^[a-z]:/#i', $path);
        $relative = match (true) {
            false !== $position => substr('/' . $path, $position + \strlen((string) $marker)),
            $absolute => basename($path),
            default => $path,
        };
        $parts = array_filter(explode('/', $relative), static fn (string $part): bool => '' !== $part && '.' !== $part && '..' !== $part);

        return mb_substr(implode('/', $parts), 0, 500);
    }
}
