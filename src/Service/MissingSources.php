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
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The civil records still missing among the ancestors of a person, generation after generation: a birth, a death or the marriage of two ancestors whose events no citation proves (see AncestorReliability::proves()), the records searched for in vain left out
class MissingSources implements ResetInterface
{
    // The events standing for each record, the first one given the date and place shown
    public const array EVENTS = ['birth' => ['BIRT', 'CHR', 'BAPM'], 'death' => ['DEAT', 'BURI'], 'marriage' => ['MARR']];

    // The order of an ancestor's records
    private const array ORDER = ['birth', 'marriage', 'death'];

    /** @var array<string, list<array{generation: int, records: list<array<string, mixed>>}>> */
    private array $generations = [];

    /** @var array<string, list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}>> */
    private array $missing = [];

    /** @var array<string, true>|null */
    private ?array $unfound = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TagAwareCacheInterface $cache,
        private readonly UnfoundRecordRepository $unfoundRecordRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // The generations, the missing records and the records searched for in vain read again by the next request, a record marked in between being left out
    public function reset(): void
    {
        $this->generations = [];
        $this->missing = [];
        $this->unfound = null;
    }

    // Every generation of the ancestors of a person still missing records, the nearest first, each with the records it misses; empty when nothing is missing or nobody has this id
    /** @return list<array{generation: int, records: list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<Person>, event: ?Event, tie: array{relation: string, parameters: array<string, int>}|null}>}> */
    public function generations(string $xref): array
    {
        if (\array_key_exists($xref, $this->generations)) {
            return $this->generations[$xref];
        }

        $generations = [];
        foreach ($this->hydrate($this->sorted($this->missing($xref))) as $record) {
            $generations[$record['generation']] ??= ['generation' => $record['generation'], 'records' => []];
            $generations[$record['generation']]['records'][] = $record;
        }

        return $this->generations[$xref] = array_values($generations);
    }

    // The nearest generation of the ancestors of a person still missing records, only its own records read, null when nothing is missing or nobody has this id
    /** @return array{generation: int, records: list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<Person>, event: ?Event, tie: array{relation: string, parameters: array<string, int>}|null}>}|null */
    public function nextGeneration(string $xref): ?array
    {
        $records = $this->missing($xref);
        if ([] === $records) {
            return null;
        }

        $generation = min(array_column($records, 'generation'));

        return ['generation' => $generation, 'records' => $this->hydrate($this->sorted(array_filter($records, static fn (array $record): bool => $generation === $record['generation'])))];
    }

    // The records of one person or couple the ancestors of the root miss, whatever their generation
    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<Person>, event: ?Event, tie: array{relation: string, parameters: array<string, int>}|null}> */
    public function ofPerson(string $rootXref, string $xref): array
    {
        return $this->hydrate($this->sorted(array_filter($this->missing($rootXref), static fn (array $record): bool => \in_array($xref, $record['people'], true))));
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

    // Generation after generation, branch after branch, each ancestor's birth before the marriage and the death
    /**
     * @param array<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}> $records
     *
     * @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}>
     */
    private function sorted(array $records): array
    {
        $order = array_flip(self::ORDER);
        usort($records, static fn (array $a, array $b): int => [$a['generation'], $a['number'], $order[$a['kind']]] <=> [$b['generation'], $b['number'], $order[$b['kind']]]);

        return $records;
    }

    // The records missing among the ancestors of a person, those searched for in vain left out, kept for the request
    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}> */
    private function missing(string $xref): array
    {
        if (\array_key_exists($xref, $this->missing)) {
            return $this->missing[$xref];
        }
        $this->unfound ??= $this->unfoundRecordRepository->keys();

        return $this->missing[$xref] = array_values(array_filter($this->all($xref), fn (array $record): bool => !isset($this->unfound[$record['key']])));
    }

    // Every record missing among the ancestors of a person, kept until the next import: plain values, the people and events read again for the generation shown
    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}> */
    private function all(string $xref): array
    {
        return $this->cache->get('c975l_genealogy_missing_' . hash('xxh128', $xref), function (ItemInterface $item) use ($xref): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return $this->compute($xref);
        });
    }

    /** @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}> */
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
            $records[] = $this->record('birth', [...$person->getEvents()], $generation, $number, $person->getXref(), $people);
            if ($person->isDeceased() || null !== $person->getDeathYear()) {
                $records[] = $this->record('death', [...$person->getEvents()], $generation, $number, $person->getXref(), $people);
            }

            // The marriage of the parents, listed with them
            $family = $person->getParentFamily();
            if (null !== $family && (isset($ancestors[2 * $number]) || isset($ancestors[2 * $number + 1]))) {
                $spouses = array_values(array_map(static fn (Person $spouse): string => $spouse->getXref(), array_filter([$family->getHusband(), $family->getWife()])));
                $records[] = $this->record('marriage', [...$family->getEvents()], $generation + 1, 2 * $number, $family->getXref(), $spouses);
            }
        }

        // An ancestor reached twice is asked for once, at the nearest place
        $unique = [];
        foreach (array_filter($records) as $record) {
            $unique[$record['key']] ??= $record;
        }

        return array_values($unique);
    }

    // A record unless one of its events is proven, with the event giving its date and place
    /**
     * @param list<Event>  $events
     * @param list<string> $people
     *
     * @return array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}|null
     */
    private function record(string $kind, array $events, int $generation, int $number, string $xref, array $people): ?array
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
        ];
    }

    // How the people of a record of this generation are tied to the root, named as Kinship names an ancestor; none for the root themselves
    /** @return array{relation: string, parameters: array<string, int>}|null */
    public static function tie(int $generation): ?array
    {
        if ($generation < 2) {
            return null;
        }
        [$relation, $parameters] = Kinship::name(0, $generation - 1, false);

        return ['relation' => $relation, 'parameters' => $parameters];
    }

    // The records with their people and events read again, in the queries of the generation shown
    /**
     * @param list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<string>, event: ?int}> $records
     *
     * @return list<array{key: string, kind: string, generation: int, number: int, xref: string, people: list<Person>, event: ?Event, tie: array{relation: string, parameters: array<string, int>}|null}>
     */
    private function hydrate(array $records): array
    {
        if ([] === $records) {
            return [];
        }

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
                'generation' => $record['generation'],
                'number' => $record['number'],
                'xref' => $record['xref'],
                'people' => array_values(array_filter(array_map(static fn (string $xref): ?Person => $people[$xref] ?? null, $record['people']))),
                'event' => null !== $record['event'] ? $events[$record['event']] ?? null : null,
                'tie' => self::tie($record['generation']),
            ];
        }

        return $hydrated;
    }
}
