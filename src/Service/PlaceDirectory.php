<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Place;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Symfony\Component\String\UnicodeString;

// The places of the tree: each with how many events happened there, and what happened in one of them
class PlaceDirectory
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Every place with its number of events, in alphabetical order whatever the accents
    /** @return list<array{place: Place, events: int}> */
    public function all(): array
    {
        /** @var list<array{0: Place, events: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l', 'COUNT(e.id) AS events')
            ->from(Place::class, 'l')
            ->leftJoin(Event::class, 'e', Join::ON, 'e.place = l')
            ->groupBy('l.id')
            ->getQuery()
            ->getResult();
        $places = array_map(static fn (array $row): array => ['place' => $row[0], 'events' => (int) $row['events']], $rows);
        usort($places, static fn (array $a, array $b): int => strcmp(self::sortable($a['place']->getName()), self::sortable($b['place']->getName())));

        return $places;
    }

    // The places under the first letter of their name without accent, # for those starting otherwise, in the order given
    /**
     * @param list<array{place: Place, events: int}> $places
     *
     * @return array<string, list<array{place: Place, events: int}>>
     */
    public static function letters(array $places): array
    {
        $letters = [];
        foreach ($places as $item) {
            $letter = strtoupper(substr(self::sortable($item['place']->getName()), 0, 1));
            $letters[ctype_alpha($letter) ? $letter : '#'][] = $item;
        }

        return $letters;
    }

    // What happened in a place, in date order, the undated last, each with its person or couple loaded
    /** @return list<Event> */
    public function events(Place $place): array
    {
        /** @var list<Event> $events */
        $events = $this->entityManager->createQueryBuilder()
            ->select('e', 'p', 'f', 'h', 'w')
            ->addSelect('CASE WHEN e.dateSort IS NULL THEN 1 ELSE 0 END AS HIDDEN undated')
            ->from(Event::class, 'e')
            ->leftJoin('e.person', 'p')
            ->leftJoin('e.family', 'f')
            ->leftJoin('f.husband', 'h')
            ->leftJoin('f.wife', 'w')
            ->where('e.place = :place')
            ->setParameter('place', $place)
            ->addOrderBy('undated', \SortDirection::Ascending)
            ->addOrderBy('e.dateSort', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $events;
    }

    private static function sortable(string $text): string
    {
        return new UnicodeString($text)->ascii()->lower()->toString();
    }
}
