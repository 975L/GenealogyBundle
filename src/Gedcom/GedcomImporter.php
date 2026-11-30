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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use Doctrine\ORM\EntityManagerInterface;

// Brings a GEDCOM into the database, which is only ever a read-only copy of it: each record is updated under its id rather than the tables emptied, so that whatever points to a person by that id survives, and a record the file no longer holds is removed
class GedcomImporter
{
    public function __construct(
        private readonly GedcomParser $gedcomParser,
        private readonly RecordMapper $recordMapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // Imports the file, unless the last import already read this very content and $force is not set; a file that is no GEDCOM or holds nobody throws InvalidGedcomException before anything is touched
    public function import(string $path, bool $force = false): ImportReport
    {
        // The media folder counts as part of the content: the same file read with another one gives other paths
        $mediaRoot = (string) $this->configService->get('genealogy-media-root');
        $checksum = hash('sha256', hash_file('sha256', $path) . "\0" . $mediaRoot);
        $last = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending]);
        if (!$force && $last instanceof ImportLog && $checksum === $last->getChecksum()) {
            return new ImportReport($last->getCounts(), 0, true);
        }

        $records = $this->gedcomParser->parseFile($path);
        if ([] === ($records['INDI'] ?? [])) {
            throw new InvalidGedcomException('This GEDCOM holds nobody: importing it would remove the whole tree.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($records, $checksum, $mediaRoot): ImportReport {
            $removed = 0;
            $media = $this->sync(Media::class, $records['OBJE'] ?? [], $removed);
            $people = $this->sync(Person::class, $records['INDI'], $removed);
            $families = $this->sync(Family::class, $records['FAM'] ?? [], $removed);

            $this->recordMapper->start($records['NOTE'] ?? [], $mediaRoot, $this->entityManager->getRepository(Place::class)->findAll());
            foreach ($records['OBJE'] ?? [] as $xref => $node) {
                $this->recordMapper->mapMedia($media[$xref], $node);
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

            $counts = ['people' => \count($people), 'families' => \count($families), 'media' => \count($media), 'places' => \count($places)];
            $this->entityManager->persist(new ImportLog($checksum, $counts));
            $this->entityManager->flush();

            return new ImportReport($counts, $removed, false);
        });
    }

    // The entities of one record type keyed by id: those already stored are kept, the missing created, the ones the file no longer holds removed and counted
    /**
     * @template T of Person|Family|Media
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
