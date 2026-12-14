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

// The agenda laid out as a calendar: a month in weeks from Monday, each day with the births, marriages and deaths that happened on it in any year
class AgendaView
{
    public function __construct(
        private readonly TreeCalendar $treeCalendar,
    ) {
    }

    // The days of the month holding the date, week after week, the one asked for marked, with the first days of the previous and next months
    /** @return array{date: \DateTimeImmutable, previous: \DateTimeImmutable, next: \DateTimeImmutable, weeks: list<list<array{date: \DateTimeImmutable, current: bool, today: bool, chosen: bool, events: list<Event>}>>} */
    public function of(\DateTimeImmutable $date, \DateTimeImmutable $today, ?\DateTimeImmutable $chosen = null): array
    {
        $date = $date->setTime(0, 0)->modify('first day of this month');
        $start = self::monday($date);
        $end = self::monday($date->modify('last day of this month'))->modify('+6 days');
        $events = $this->events($start, $end);

        $weeks = [];
        for ($day = $start, $index = 0; $day <= $end; $day = $day->modify('+1 day'), ++$index) {
            $weeks[intdiv($index, 7)][] = [
                'date' => $day,
                'current' => $day->format('n') === $date->format('n'),
                'today' => $day->format('Y-m-d') === $today->format('Y-m-d'),
                'chosen' => $day->format('Y-m-d') === $chosen?->format('Y-m-d'),
                'events' => self::eventsOf($events, $day),
            ];
        }

        return ['date' => $date, 'previous' => $date->modify('-1 month'), 'next' => $date->modify('+1 month'), 'weeks' => array_values($weeks)];
    }

    // The Monday of the week of a date
    private static function monday(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->modify('-' . ((int) $date->format('N') - 1) . ' days');
    }

    // The events of the months the days cover, by month and day, a query per month
    /** @return array<string, list<Event>> */
    private function events(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $events = [];
        $months = array_unique([(int) $start->format('n'), (int) $start->modify('+15 days')->format('n'), (int) $end->format('n')]);
        foreach ($months as $month) {
            foreach ($this->treeCalendar->of($month) as $event) {
                $events[$event->getMonth() . '-' . $event->getDay()][] = $event;
            }
        }

        return $events;
    }

    // The events of a day, those of the 29th of February joining the 28th in a year without one
    /**
     * @param array<string, list<Event>> $events
     *
     * @return list<Event>
     */
    private static function eventsOf(array $events, \DateTimeImmutable $day): array
    {
        $found = $events[$day->format('n-j')] ?? [];
        if ('2-28' === $day->format('n-j') && !$day->format('L')) {
            $found = [...$found, ...$events['2-29'] ?? []];
        }

        return $found;
    }
}
