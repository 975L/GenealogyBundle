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
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// Brings a GEDCOM into the database, which is only ever a read-only copy of it: each record is updated under its id rather than the tables emptied, so that whatever points to a person by that id survives, and a record the file no longer holds is removed
class GedcomImporter
{
    public function __construct(
        private readonly GedcomParser $gedcomParser,
        private readonly RecordMapper $recordMapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
        private readonly HistoryRecorder $historyRecorder,
    ) {
    }

    // Imports the file, unless the last import already read this very content and $force is not set, the history then holding it already; $former being the file imported before, which the history compares it to; a file that is no GEDCOM or holds nobody throws InvalidGedcomException before anything is touched
    public function import(string $path, bool $force = false, ?string $former = null): ImportReport
    {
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
            $added = [];
            $media = $this->sync(Media::class, $records['OBJE'] ?? [], $removed, $added);
            $sources = $this->sync(Source::class, $records['SOUR'] ?? [], $removed, $added);
            $people = $this->sync(Person::class, $records['INDI'], $removed, $added);
            $families = $this->sync(Family::class, $records['FAM'] ?? [], $removed, $added);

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
            $this->entityManager->persist(new ImportLog($checksum, $counts));
            $this->announce($added);
            $this->historyRecorder->record($records, $formerRecords, $last?->getImportedAt());
            $this->entityManager->flush();

            return new ImportReport($counts, $removed, false);
        });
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

    // A news telling the people and documents the import brought, none when it brought neither
    /** @param array<class-string, int> $added */
    private function announce(array $added): void
    {
        $lines = [];
        foreach ([Person::class => 'label.genealogy_news_import_people', Media::class => 'label.genealogy_news_import_media'] as $class => $key) {
            if (0 < ($added[$class] ?? 0)) {
                $lines[] = $this->translator->trans($key, ['%count%' => $added[$class]], 'genealogy');
            }
        }

        if ([] !== $lines) {
            $this->entityManager->persist(new NewsItem()->setDate(new \DateTimeImmutable('today'))->setContent(implode(' ; ', $lines)));
        }
    }

    // The entities of one record type keyed by id: those already stored are kept, the missing created and counted, the ones the file no longer holds removed and counted
    /**
     * @template T of Person|Family|Media|Source
     *
     * @param class-string<T>           $class
     * @param array<string, GedcomNode> $nodes
     * @param array<class-string, int>  $added
     *
     * @return array<string, T>
     */
    private function sync(string $class, array $nodes, int &$removed, array &$added): array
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
                $added[$class] = ($added[$class] ?? 0) + 1;
            }
        }

        return $entities;
    }
}
