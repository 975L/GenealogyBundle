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
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// The people a media of the tree is attached to, those of a family being its couple
class MediaPeople
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The people each media is attached to, by the media's id, read in two queries for the whole list: those it is attached to, then the couples of the families it is attached to
    /**
     * @param list<Media> $media
     *
     * @return array<int, list<Person>>
     */
    public function of(array $media): array
    {
        if ([] === $media) {
            return [];
        }

        $people = [];
        foreach ($this->entityManager->createQuery('SELECT p, m.id AS media FROM ' . Person::class . ' p JOIN p.media m WHERE m IN (:media) ORDER BY p.xref')->setParameter('media', $media)->getResult() as $row) {
            $people[(int) $row['media']][] = $row[0];
        }
        foreach ($this->entityManager->createQuery('SELECT f, h, w, m.id AS media FROM ' . Family::class . ' f JOIN f.media m LEFT JOIN f.husband h LEFT JOIN f.wife w WHERE m IN (:media) ORDER BY f.xref')->setParameter('media', $media)->getResult() as $row) {
            foreach (array_filter([$row[0]->getHusband(), $row[0]->getWife()]) as $spouse) {
                $people[(int) $row['media']][] = $spouse;
            }
        }

        return $people;
    }

    // The media of the tree a file of the media folder is, and the people it is attached to, each once; nothing when the GEDCOM does not name that file
    /** @return array{media: ?Media, people: list<Person>} */
    public function ofPath(string $path): array
    {
        $media = $this->entityManager->getRepository(Media::class)->findOneBy(['path' => $path]);
        if (null === $media) {
            return ['media' => null, 'people' => []];
        }

        $people = [];
        foreach ($this->of([$media])[(int) $media->getId()] ?? [] as $person) {
            $people[$person->getXref()] = $person;
        }

        return ['media' => $media, 'people' => array_values($people)];
    }
}
