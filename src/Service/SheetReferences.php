<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;

// What a person's sheet points to by id beside the family: the sources its citations name and the people of its associations, each read in one query for the whole sheet
class SheetReferences
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The sources cited by the person, their events, their unions and the events of those, by their id in the genealogy software
    /**
     * @param list<Family> $families
     *
     * @return array<string, Source>
     */
    public function sources(Person $person, array $families = []): array
    {
        $xrefs = [];
        foreach ([$person, ...$person->getEvents()->toArray(), ...$families, ...array_merge(...array_map(static fn (Family $family): array => $family->getEvents()->toArray(), $families))] as $cited) {
            foreach ($cited->getCitations() as $citation) {
                $xrefs[$citation['source']] = true;
            }
        }

        // A record tied to its event without a source (EventRecords)
        unset($xrefs['']);

        return $this->byXref(Source::class, array_keys($xrefs));
    }

    // The people the person's associations name, by their id in the genealogy software
    /** @return array<string, Person> */
    public function associates(Person $person): array
    {
        return $this->byXref(Person::class, array_column($person->getAssociations(), 'xref'));
    }

    /**
     * @template T of Person|Source
     *
     * @param class-string<T> $class
     * @param list<string>    $xrefs
     *
     * @return array<string, T>
     */
    private function byXref(string $class, array $xrefs): array
    {
        if ([] === $xrefs) {
            return [];
        }

        $found = [];
        foreach ($this->entityManager->getRepository($class)->findBy(['xref' => $xrefs]) as $entity) {
            $found[$entity->getXref()] = $entity;
        }

        return $found;
    }
}
