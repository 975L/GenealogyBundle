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
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The births, marriages and deaths of the tree as a yearly calendar, for an agenda application to subscribe to: each event of a known day comes back every year, linked to the sheets of whom it concerns
class TreeCalendar
{
    // The kinds of event the calendar holds
    public const array KINDS = ['BIRT', 'MARR', 'DEAT'];

    private const int ANCHOR_YEAR = 2000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // The calendar as iCalendar text, its lines ended by CRLF and folded at 75 octets as the format asks
    public function ics(): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//c975L//GenealogyBundle//EN', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:' . self::escape($this->translator->trans('label.genealogy_calendar', [], 'genealogy'))];
        foreach ($this->of() as $event) {
            array_push($lines, ...$this->event($event));
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    // The events of a full date, of a person or of a couple, in date order: all of them, those of a month, or those of one day of the year
    /** @return list<Event> */
    public function of(?int $month = null, ?int $day = null): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('e', 'p', 'f', 'h', 'w', 'l')
            ->from(Event::class, 'e')
            ->leftJoin('e.person', 'p')
            ->leftJoin('e.family', 'f')
            ->leftJoin('f.husband', 'h')
            ->leftJoin('f.wife', 'w')
            ->leftJoin('e.place', 'l')
            ->where('e.kind IN (:kinds)')
            ->andWhere('e.day IS NOT NULL')
            ->andWhere('e.month IS NOT NULL')
            ->andWhere('e.year IS NOT NULL')
            ->andWhere('e.qualifier IS NULL')
            ->setParameter('kinds', self::KINDS)
            ->orderBy('e.month', \SortDirection::Ascending)
            ->addOrderBy('e.day', \SortDirection::Ascending)
            ->addOrderBy('e.year', \SortDirection::Ascending);
        if (null !== $month) {
            $query->andWhere('e.month = :month')->setParameter('month', $month);
        }
        if (null !== $day) {
            $query->andWhere('e.day = :day')->setParameter('day', $day);
        }

        /* @var list<Event> */
        return $query->getQuery()->getResult();
    }

    // Whether the calendar holds an event, its kind and its full date being those of() reads
    public static function holds(Event $event): bool
    {
        return \in_array($event->getKind(), self::KINDS, true) && null !== $event->getYear() && null !== $event->getMonth() && null !== $event->getDay() && null === $event->getQualifier();
    }

    // The people an event concerns: the person, or the two of the couple
    /** @return list<Person> */
    public static function people(Event $event): array
    {
        return null !== $event->getPerson() ? [$event->getPerson()] : array_values(array_filter([$event->getFamily()?->getHusband(), $event->getFamily()?->getWife()]));
    }

    // One whole day coming back every year from the year it happened, "Birth Louis MARTIN (1950)", with its place and the sheets it concerns
    /** @return list<string> */
    private function event(Event $event): array
    {
        $people = self::people($event);
        if ([] === $people) {
            return [];
        }

        $names = implode(' & ', array_map(static fn ($person): string => $person->getFullName(), $people));
        $links = array_map(fn ($person): string => $this->urlGenerator->generate('genealogy_person', ['xref' => $person->getXref()], UrlGeneratorInterface::ABSOLUTE_URL), $people);
        // Anchored in a fixed leap year rather than the year it happened: an agenda expanding a yearly rule from 1595 on is slow or refuses it, and the 29th of February still exists there
        $day = sprintf('%04d%02d%02d', self::ANCHOR_YEAR, $event->getMonth(), $event->getDay());
        $next = new \DateTimeImmutable($day)->modify('+1 day')->format('Ymd');
        $lines = [
            'BEGIN:VEVENT',
            'UID:' . strtolower(implode('-', array_map(static fn ($person): string => $person->getXref(), $people))) . '-' . strtolower($event->getKind()) . '-' . $event->getPosition() . '@genealogy',
            'DTSTAMP:' . $day . 'T000000Z',
            'SUMMARY:' . self::escape($this->translator->trans('event.' . $event->getKind(), [], 'genealogy') . ' ' . $names . ' (' . $event->getYear() . ')'),
            'DTSTART;VALUE=DATE:' . $day,
            'DTEND;VALUE=DATE:' . $next,
            'RRULE:FREQ=YEARLY',
            'TRANSP:TRANSPARENT',
            'DESCRIPTION:' . self::escape(implode("\n", $links)),
        ];
        if (null !== $event->getPlace()) {
            $lines[] = 'LOCATION:' . self::escape($event->getPlace()->getName());
        }
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    // Backslashes, commas, semicolons and line ends escaped as iCalendar asks of a text
    private static function escape(string $text): string
    {
        return str_replace(['\\', ',', ';', "\n"], ['\\\\', '\\,', '\\;', '\\n'], $text);
    }

    // A line longer than 75 octets cut into pieces, each following one starting with a space, never inside a character
    private static function fold(string $line): string
    {
        $pieces = [];
        while (\strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && 0x80 === (\ord($line[$cut]) & 0xC0)) {
                --$cut;
            }
            $pieces[] = substr($line, 0, $cut);
            $line = ' ' . substr($line, $cut);
        }
        $pieces[] = $line;

        return implode("\r\n", $pieces);
    }
}
