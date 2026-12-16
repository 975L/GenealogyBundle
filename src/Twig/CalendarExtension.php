<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\TreeCalendar;
use Twig\Attribute\AsTwigFunction;

// The calendar read from a template: the events of today for the block showing them, those of the day a person was born, and the people of an event
class CalendarExtension
{
    public function __construct(
        private readonly TreeCalendar $treeCalendar,
    ) {
    }

    /** @return list<Event> */
    #[AsTwigFunction('genealogy_today')]
    public function today(): array
    {
        $today = new \DateTimeImmutable('today');

        return $this->treeCalendar->of((int) $today->format('n'), (int) $today->format('j'));
    }

    // The births, marriages and deaths of the others on the day and month a person was born, whatever the year, none when the birth is not known to the day
    /** @return array{birth: ?Event, events: list<Event>} */
    #[AsTwigFunction('genealogy_same_day')]
    public function sameDay(Person $person): array
    {
        $birth = $person->getEvents()->findFirst(static fn (int $key, Event $event): bool => 'BIRT' === $event->getKind() && TreeCalendar::holds($event));
        if (null === $birth) {
            return ['birth' => null, 'events' => []];
        }
        $events = $this->treeCalendar->of($birth->getMonth(), $birth->getDay());

        return ['birth' => $birth, 'events' => array_values(array_filter($events, static fn (Event $event): bool => !\in_array($person, TreeCalendar::people($event), true)))];
    }

    /** @return list<Person> */
    #[AsTwigFunction('genealogy_event_people')]
    public function people(Event $event): array
    {
        return TreeCalendar::people($event);
    }
}
