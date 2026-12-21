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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use Doctrine\ORM\EntityManagerInterface;

// Where the ancestors of a person were born, generation after generation, and the places gathering them, which the map draws to show where the family came from
class AncestorPlaces
{
    // The events telling where someone was born, the baptism standing for a birth the records do not give
    private const array BIRTH = ['BIRT', 'CHR', 'BAPM'];

    // The colours the generations take in turn, each read on a light page as on a dark one: drawn into the markers from here, given to the titles by the classes genealogy-generation--1 to 8 of sass/_people.scss, which holds the same list
    public const array COLORS = ['#c0392b', '#d35400', '#b7950b', '#27ae60', '#16a085', '#2e86c1', '#7d3c98', '#c2185b'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The ancestors of the person by generation with the rank of its colour, each with their birthplace and year when known, and the places by the order their first ancestor comes in, with the generations born there; null when nobody has this id
    /** @return array{person: Person, generations: list<array{generation: int, tone: int, ancestors: list<array{number: int, person: Person, place: ?Place, year: ?int}>}>, places: list<array{place: Place, generations: list<int>, ancestors: list<array{number: int, generation: int, person: Person, year: ?int}>}>}|null */
    public function of(string $xref): ?array
    {
        // The places read at once, so that the events point at them without a query each
        $this->entityManager->getRepository(Place::class)->findAll();
        $tree = FamilyTree::load($this->entityManager, true);
        $person = $tree->get($xref);
        if (null === $person) {
            return null;
        }

        $generations = [];
        $places = [];
        foreach (AncestorTree::of($person)->people as $number => $ancestor) {
            $generation = AncestorTree::generation($number);
            $birth = self::birth($ancestor);
            $place = $birth?->getPlace();
            $year = $birth?->getYear() ?? $ancestor->getBirthYear();
            $generations[$generation]['generation'] = $generation;
            $generations[$generation]['tone'] = self::tone($generation);
            $generations[$generation]['ancestors'][] = ['number' => $number, 'person' => $ancestor, 'place' => $place, 'year' => $year];
            if (null !== $place) {
                $places[$place->getName()]['place'] = $place;
                $places[$place->getName()]['ancestors'][] = ['number' => $number, 'generation' => $generation, 'person' => $ancestor, 'year' => $year];
                $places[$place->getName()]['generations'][$generation] = $generation;
            }
        }

        return ['person' => $person, 'generations' => array_values($generations), 'places' => array_map(static fn (array $item): array => ['generations' => array_values($item['generations'])] + $item, array_values($places))];
    }

    // The rank of the colour of a generation, from 1, the person's being the first
    public static function tone(int $generation): int
    {
        return ($generation - 1) % \count(self::COLORS) + 1;
    }

    // The colour of a generation
    public static function color(int $generation): string
    {
        return self::COLORS[self::tone($generation) - 1];
    }

    // The first event of a person telling where they were born and holding a place, the first telling it otherwise
    private static function birth(Person $person): ?Event
    {
        $births = array_values(array_filter($person->getEvents()->toArray(), static fn (Event $event): bool => \in_array($event->getKind(), self::BIRTH, true)));
        foreach ($births as $event) {
            if (null !== $event->getPlace()) {
                return $event;
            }
        }

        return $births[0] ?? null;
    }
}
