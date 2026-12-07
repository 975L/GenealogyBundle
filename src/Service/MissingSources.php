<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The civil records still missing among the ancestors of a person, generation after generation: a birth, a death or the marriage of two ancestors whose events no citation proves (see AncestorReliability::proves()), the records searched for in vain left out, with where to look for each
class MissingSources implements ResetInterface
{
    // The events standing for each record, the first one given the date and place shown
    public const array EVENTS = ['birth' => ['BIRT', 'CHR', 'BAPM'], 'death' => ['DEAT', 'BURI'], 'marriage' => ['MARR']];

    // Where a record is to be looked for, each named by a translation key of its own (see where())
    public const array HINTS = ['unknown_place', 'town_hall', 'archives', 'archives_year'];

    // The order of an ancestor's records
    private const array ORDER = ['birth', 'marriage', 'death'];

    // The years a record stays with the town before reaching the archives
    public const int TOWN_HALL_YEARS = 100;

    /** @var array<string, array{generation: int, records: list<array<string, mixed>>}|null> */
    private array $generations = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
        private readonly UnfoundRecordRepository $unfoundRecordRepository,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // The generations read again by the next request, a record marked in between being left out
    public function reset(): void
    {
        $this->generations = [];
    }

    // The nearest generation of the ancestors of a person still missing records, with every record it misses, the person themselves being the first; null when nothing is missing or nobody has this id
    /** @return array{generation: int, records: list<array{key: string, kind: string, number: int, xref: string, people: list<Person>, event: ?Event, where: array{hint: string, parameters: array<string, string>}}>}|null */
    public function nextGeneration(string $xref): ?array
    {
        if (\array_key_exists($xref, $this->generations)) {
            return $this->generations[$xref];
        }

        $unfound = $this->unfoundRecordRepository->keys();
        $records = array_values(array_filter($this->all($xref), static fn (array $record): bool => !isset($unfound[$record['key']])));
        if ([] === $records) {
            return $this->generations[$xref] = null;
        }

        $generation = min(array_column($records, 'generation'));
        $records = array_values(array_filter($records, static fn (array $record): bool => $generation === $record['generation']));

        // Branch after branch, each ancestor's birth before the marriage and the death
        $order = array_flip(self::ORDER);
        usort($records, static fn (array $a, array $b): int => [$a['number'], $order[$a['kind']]] <=> [$b['number'], $order[$b['kind']]]);

        return $this->generations[$xref] = ['generation' => $generation, 'records' => $this->hydrate($records)];
    }

    // The records of one person or couple among those the nearest generation of the root misses
    /** @return list<array{key: string, kind: string, number: int, xref: string, people: list<Person>, event: ?Event, where: array{hint: string, parameters: array<string, string>}}> */
    public function ofPerson(string $rootXref, string $xref): array
    {
        return array_values(array_filter($this->nextGeneration($rootXref)['records'] ?? [], static fn (array $record): bool => array_any($record['people'], static fn (Person $person): bool => $xref === $person->getXref())));
    }

    // The record named in words, "Birth of Jean Martin", null when its person or family is not in the tree or the kind is unknown
    public function label(string $xref, string $kind): ?string
    {
        if (!isset(self::EVENTS[$kind])) {
            return null;
        }

        $record = 'marriage' === $kind ? $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => $xref]) : $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]);
        $people = $record instanceof Family ? array_values(array_filter([$record->getHusband(), $record->getWife()])) : array_filter([$record]);
        if ([] === $people) {
            return null;
        }

        return $this->translator->trans('missing_source.' . $kind, ['%name%' => implode(' & ', array_map(static fn (Person $person): string => $person->getFullName(), $people))], 'genealogy');
    }

    // Where to look for a record, read from its place as the GEDCOM writes it, the town first then what holds it ("Town, Region, Country"), and from its year: the town itself for a recent record, the archives holding its registers otherwise
    /** @return array{hint: string, parameters: array<string, string>} */
    public static function where(?string $place, ?int $year, int $thisYear): array
    {
        $parts = array_values(array_filter(array_map(trim(...), explode(',', (string) $place)), static fn (string $part): bool => '' !== $part));
        if ([] === $parts) {
            return ['hint' => 'unknown_place', 'parameters' => []];
        }

        $parameters = ['%town%' => $parts[0], '%region%' => \count($parts) > 1 ? ' (' . implode(', ', \array_slice($parts, 1)) . ')' : '', '%year%' => (string) $year];
        $hint = match (true) {
            null === $year => 'archives',
            $year > $thisYear - self::TOWN_HALL_YEARS => 'town_hall',
            default => 'archives_year',
        };

        return ['hint' => $hint, 'parameters' => $parameters];
    }

    // Every record missing among the ancestors of a person, kept until the next import: plain values, the people and events read again for the generation shown
    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int, where: array{hint: string, parameters: array<string, string>}}> */
    private function all(string $xref): array
    {
        return $this->cache->get('c975l_genealogy_missing_' . hash('xxh128', $xref), function (ItemInterface $item) use ($xref): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return $this->compute($xref);
        });
    }

    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int, where: array{hint: string, parameters: array<string, string>}}> */
    private function compute(string $xref): array
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $root = $tree->get($xref);
        if (null === $root) {
            return [];
        }

        $ancestors = AncestorTree::of($root)->people;
        $records = [];
        foreach ($ancestors as $number => $person) {
            $generation = AncestorTree::generation($number);
            $people = [$person->getXref()];
            $records[] = $this->record('birth', [...$person->getEvents()], $generation, $number, $person->getXref(), $people, $person->getBirthYear());
            if ($person->isDeceased() || null !== $person->getDeathYear()) {
                $records[] = $this->record('death', [...$person->getEvents()], $generation, $number, $person->getXref(), $people, $person->getDeathYear());
            }

            // The marriage of the parents, listed with them
            $family = $person->getParentFamily();
            if (null !== $family && (isset($ancestors[2 * $number]) || isset($ancestors[2 * $number + 1]))) {
                $spouses = array_values(array_map(static fn (Person $spouse): string => $spouse->getXref(), array_filter([$family->getHusband(), $family->getWife()])));
                $records[] = $this->record('marriage', [...$family->getEvents()], $generation + 1, 2 * $number, $family->getXref(), $spouses, null);
            }
        }

        // An ancestor reached twice is asked for once, at the nearest place
        $unique = [];
        foreach (array_filter($records) as $record) {
            $unique[$record['key']] ??= $record;
        }

        return array_values($unique);
    }

    // A record unless one of its events is proven, with the event giving its date and place and where to look for it
    /**
     * @param list<Event>  $events
     * @param list<string> $people
     *
     * @return array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int, where: array{hint: string, parameters: array<string, string>}}|null
     */
    private function record(string $kind, array $events, int $generation, int $number, string $xref, array $people, ?int $year): ?array
    {
        $shown = null;
        foreach (self::EVENTS[$kind] as $eventKind) {
            foreach ($events as $event) {
                if ($eventKind !== $event->getKind()) {
                    continue;
                }
                if (array_any($event->getCitations(), AncestorReliability::proves(...))) {
                    return null;
                }
                $shown ??= $event;
            }
        }

        return [
            'key' => $xref . ':' . $kind,
            'kind' => $kind,
            'generation' => $generation,
            'number' => $number,
            'xref' => $xref,
            'people' => $people,
            'event' => $shown?->getId(),
            'where' => self::where($shown?->getPlace()?->getName(), $shown?->getYear() ?? $year, (int) $this->clock->now()->format('Y')),
        ];
    }

    // The records with their people and events read again, in the queries of the generation shown
    /**
     * @param list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int, where: array{hint: string, parameters: array<string, string>}}> $records
     *
     * @return list<array{key: string, kind: string, number: int, xref: string, people: list<Person>, event: ?Event, where: array{hint: string, parameters: array<string, string>}}>
     */
    private function hydrate(array $records): array
    {
        $people = [];
        $xrefs = array_values(array_unique(array_merge([], ...array_column($records, 'people'))));
        foreach ($this->entityManager->getRepository(Person::class)->findBy(['xref' => $xrefs]) as $person) {
            $people[$person->getXref()] = $person;
        }

        $events = [];
        $ids = array_values(array_filter(array_column($records, 'event')));
        if ([] !== $ids) {
            /** @var list<Event> $found */
            $found = $this->entityManager->createQueryBuilder()->select('e', 'p')->from(Event::class, 'e')->leftJoin('e.place', 'p')->where('e.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult();
            foreach ($found as $event) {
                $events[$event->getId()] = $event;
            }
        }

        $hydrated = [];
        foreach ($records as $record) {
            $hydrated[] = [
                'key' => $record['key'],
                'kind' => $record['kind'],
                'number' => $record['number'],
                'xref' => $record['xref'],
                'people' => array_values(array_filter(array_map(static fn (string $xref): ?Person => $people[$xref] ?? null, $record['people']))),
                'event' => null !== $record['event'] ? $events[$record['event']] ?? null : null,
                'where' => $record['where'],
            ];
        }

        return $hydrated;
    }
}
