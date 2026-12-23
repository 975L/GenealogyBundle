<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;

// Brings a GEDCOM into the database, which is only ever a read-only copy of it: each record is updated in place rather than the tables emptied, a person or a family found again by RecordMatcher whatever id the software numbers it with this time, so that whatever points to them by their uid survives, and a record the file no longer holds is removed
class GedcomImporter
{
    public function __construct(
        private readonly GedcomParser $gedcomParser,
        private readonly RecordMapper $recordMapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
        private readonly HistoryRecorder $historyRecorder,
        private readonly FactDetector $factDetector,
        private readonly RecordMatcher $recordMatcher,
        private readonly UidBackfill $uidBackfill,
        private readonly Duplicates $duplicates,
    ) {
    }

    // Imports the file, unless the last import already read this very content and $force is not set, the history then holding it already; $former being the file imported before, which the history compares it to; a file that is no GEDCOM or holds nobody throws InvalidGedcomException before anything is touched
    public function import(string $path, bool $force = false, ?string $former = null): ImportReport
    {
        $this->uidBackfill->run();

        // The media folder and the mapper's version count as part of the content: the same file read with another folder or by a mapper reading more gives another tree
        $mediaRoot = (string) $this->configService->get('genealogy-media-root');
        $checksum = hash('sha256', hash_file('sha256', $path) . "\0" . $mediaRoot . "\0" . RecordMapper::VERSION);
        $last = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending]);
        if (!$force && $last instanceof ImportLog && $checksum === $last->getChecksum() && !$this->historyRecorder->isEmpty()) {
            return new ImportReport($last->getCounts(), 0, true);
        }

        $records = $this->gedcomParser->parseFile($path);
        if ([] === ($records['INDI'] ?? [])) {
            throw new InvalidGedcomException('This GEDCOM holds nobody: importing it would remove the whole tree.');
        }

        $formerRecords = $this->former($former);

        return $this->entityManager->wrapInTransaction(function () use ($records, $formerRecords, $last, $checksum, $mediaRoot): ImportReport {
            $removed = 0;
            $media = $this->sync(Media::class, $records['OBJE'] ?? [], $removed);
            $sources = $this->sync(Source::class, $records['SOUR'] ?? [], $removed);
            $formerUids = $this->uids();
            [$people, $checks] = $this->syncPeople($records, $removed);
            $families = $this->syncFamilies($records, $people, $removed);

            $this->recordMapper->start($records['NOTE'] ?? [], $mediaRoot, $this->entityManager->getRepository(Place::class)->findAll());
            foreach ($records['OBJE'] ?? [] as $xref => $node) {
                $this->recordMapper->mapMedia($media[$xref], $node);
            }
            foreach ($records['SOUR'] ?? [] as $xref => $node) {
                $this->recordMapper->mapSource($sources[$xref], $node);
            }
            foreach ($records['INDI'] as $xref => $node) {
                $this->recordMapper->mapPerson($people[$xref], $node, $families, $media);
            }
            foreach ($records['FAM'] ?? [] as $xref => $node) {
                $this->recordMapper->mapFamily($families[$xref], $node, $people, $media);
            }

            $places = $this->recordMapper->getPlaces();
            foreach ($places as $place) {
                $this->entityManager->persist($place);
            }

            foreach ($this->recordMapper->getUnusedPlaces() as $place) {
                $this->entityManager->remove($place);
                ++$removed;
            }

            $counts = ['people' => \count($people), 'families' => \count($families), 'media' => \count($media), 'sources' => \count($sources), 'places' => \count($places)];
            $log = new ImportLog($checksum, $counts);
            $this->entityManager->persist($log);
            $since = $this->lastHistoryId();
            $this->historyRecorder->record($records, $formerRecords, $last?->getImportedAt(), self::uidsOf($people) + self::uidsOf($families), $formerUids);
            $this->entityManager->flush();

            // Each pair to check knows the history this import wrote, which ImportChecks rewrites once answered
            $until = $this->lastHistoryId();
            $log->setChecks(array_map(static fn (array $check): array => ['since' => $since, 'until' => $until] + $check, $checks));

            // The facts found on the tree as flushed, dated by the history just written, and the people who may be one
            $this->factDetector->detect();
            $this->duplicates->detect();
            $this->entityManager->flush();

            return new ImportReport($counts, $removed, false);
        });
    }

    // The id of the latest history entry, 0 when there is none
    private function lastHistoryId(): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('MAX(h.id)')->from(HistoryEntry::class, 'h')->getQuery()->getSingleScalarResult();
    }

    // The records of the file imported before, null when it is gone or no longer reads
    /** @return array<string, array<string, GedcomNode>>|null */
    private function former(?string $path): ?array
    {
        try {
            return null !== $path && is_file($path) ? $this->gedcomParser->parseFile($path) : null;
        } catch (InvalidGedcomException) {
            return null;
        }
    }

    // The people of the file by their id in it: those found again kept with their uid and given their new id, the others created, the ones the file no longer holds removed and counted; with the pairs to check
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return array{array<string, Person>, list<array{kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}>}
     */
    private function syncPeople(array $records, int &$removed): array
    {
        $match = $this->recordMatcher->people($this->entityManager->getRepository(Person::class)->findAll(), $records);

        // Told before the people take their new id and names
        $checks = array_map(fn (array $check): array => self::check($check[0], $check[1], $check[2], $records['INDI'][$check[2]]), $match['checks']);
        $people = $this->kept($match['matched'], $match['removed'], $removed);
        foreach (array_keys($records['INDI']) as $xref) {
            $people[$xref] ??= $this->created(new Person((string) $xref));
        }

        return [$people, array_map(static fn (array $check): array => ['uid' => RecordMatcher::REPLACED === $check['kind'] ? $people[$check['xref']]->getUid() : $check['uid']] + $check, $checks)];
    }

    // The families of the file by their id in it, found again by their people once these are
    /**
     * @param array<string, array<string, GedcomNode>> $records
     * @param array<string, Person>                    $people
     *
     * @return array<string, Family>
     */
    private function syncFamilies(array $records, array $people, int &$removed): array
    {
        $match = $this->recordMatcher->families($this->entityManager->getRepository(Family::class)->findAll(), $records, $people);
        $families = $this->kept($match['matched'], $match['removed'], $removed);
        foreach (array_keys($records['FAM'] ?? []) as $xref) {
            $families[$xref] ??= $this->created(new Family((string) $xref));
        }

        return $families;
    }

    // The records found again given their new id, the others removed and counted
    /**
     * @template T of Person|Family
     *
     * @param array<string, T> $matched
     * @param list<T>          $gone
     *
     * @return array<string, T>
     */
    private function kept(array $matched, array $gone, int &$removed): array
    {
        foreach ($gone as $record) {
            $this->entityManager->remove($record);
            ++$removed;
        }
        $kept = [];
        foreach ($matched as $xref => $record) {
            $kept[(string) $xref] = $record->setXref((string) $xref);
        }

        return $kept;
    }

    /**
     * @template T of Person|Family
     *
     * @param T $record
     *
     * @return T
     */
    private function created(Person | Family $record): Person | Family
    {
        $this->entityManager->persist($record);

        return $record;
    }

    // A pair to check as ImportLog keeps it, the uid of a person created being set once they are
    /** @return array{kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string} */
    private static function check(string $kind, Person $person, string $xref, GedcomNode $node): array
    {
        return [
            'kind' => $kind,
            'uid' => $person->getUid(),
            'formerUid' => $person->getUid(),
            'xref' => $xref,
            'formerXref' => $person->getReference(),
            'name' => Person::writtenName(...RecordMapper::name($node->first('NAME'))),
            'formerName' => $person->getFullName(),
            'answer' => null,
        ];
    }

    // The uids of the people and families stored, by the id the file imported before numbers them with
    /** @return array<string, string> */
    private function uids(): array
    {
        return self::uidsOf($this->entityManager->getRepository(Person::class)->findAll()) + self::uidsOf($this->entityManager->getRepository(Family::class)->findAll());
    }

    /**
     * @param array<Person|Family> $records
     *
     * @return array<string, string>
     */
    private static function uidsOf(array $records): array
    {
        $uids = [];
        foreach ($records as $record) {
            $uids[$record->getXref()] = $record->getUid();
        }

        return $uids;
    }

    // The entities of one record type keyed by id: those already stored are kept, the missing created, the ones the file no longer holds removed and counted
    /**
     * @template T of Media|Source
     *
     * @param class-string<T>           $class
     * @param array<string, GedcomNode> $nodes
     *
     * @return array<string, T>
     */
    private function sync(string $class, array $nodes, int &$removed): array
    {
        $entities = [];
        foreach ($this->entityManager->getRepository($class)->findAll() as $entity) {
            if (!isset($nodes[$entity->getXref()])) {
                $this->entityManager->remove($entity);
                ++$removed;

                continue;
            }

            $entities[$entity->getXref()] = $entity;
        }

        foreach (array_keys($nodes) as $xref) {
            if (!isset($entities[$xref])) {
                $entities[$xref] = new $class((string) $xref);
                $this->entityManager->persist($entities[$xref]);
            }
        }

        return $entities;
    }
}
