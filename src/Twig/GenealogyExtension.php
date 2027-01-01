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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\LifeLine;
use c975L\GenealogyBundle\Service\TreeCalendar;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// How the pages write what the tree holds: a date in the reader's language whatever the GEDCOM wrote, a life span, a whole life, what follows a person's name
class GenealogyExtension
{
    // The types Gramps writes in English for its own kinds of event, each by its key in "event_type.*"; any other type is the user's own, shown as written
    public const array GRAMPS_TYPES = [
        'Alternate Birth' => 'alternate_birth',
        'Alternate Marriage' => 'alternate_marriage',
        'Award' => 'award',
        'Blessing' => 'blessing',
        'Cause Of Death' => 'cause_of_death',
        'Degree' => 'degree',
        'Elected' => 'elected',
        'First Communion' => 'first_communion',
        'Medical Information' => 'medical_information',
        'Military Service' => 'military_service',
        'Nobility Title' => 'nobility_title',
        'Ordination' => 'ordination',
        'Religion' => 'religion',
    ];

    // The languages declining a month after "about", "after" or "before", their dates written in figures behind such a word
    private const array NUMERIC_LOCALES = ['cs', 'el', 'et', 'hr', 'lt', 'lv', 'sk', 'sl'];

    // The Polish months after "po" and after "przed" or "między", two cases ICU does not give
    private const array POLISH_LOCATIVE = ['styczniu', 'lutym', 'marcu', 'kwietniu', 'maju', 'czerwcu', 'lipcu', 'sierpniu', 'wrześniu', 'październiku', 'listopadzie', 'grudniu'];

    private const array POLISH_INSTRUMENTAL = ['styczniem', 'lutym', 'marcem', 'kwietniem', 'majem', 'czerwcem', 'lipcem', 'sierpniem', 'wrześniem', 'październikiem', 'listopadem', 'grudniem'];

    /** @var array<string, string> */
    private static array $patterns = [];

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    // An event's date in words, "about 1850", "26 December 1922", "from 8 January 1851 to 1863", the text of the GEDCOM when it names no Gregorian year
    #[AsTwigFilter('genealogy_date')]
    public function date(Event $event, ?string $locale = null): string
    {
        if (null === $event->getYear()) {
            return (string) $event->getDateRaw();
        }

        $locale ??= $this->translator->getLocale();
        $end = $event->getEndYear();
        $qualifier = EventActs::qualifier($event->getQualifier(), $end);
        $text = match (true) {
            null === $event->getMonth() => (string) $event->getYear(),
            null !== $qualifier && \in_array($locale, self::NUMERIC_LOCALES, true) => self::format($event, null !== $event->getDay() ? 'yMd' : 'yM', $locale),
            null !== $event->getDay() => self::format($event, 'yMMMMd', $locale),
            'pl' === $locale => self::polishMonth($event, $qualifier) . ' ' . $event->getYear(),
            default => self::format($event, 'yMMMM', $locale),
        };

        // A period opening on a known day is told with the article some languages join to it ("du 8 janvier 1851")
        if (null !== $event->getDay() && \in_array($qualifier, ['from', 'from_open'], true)) {
            $qualifier .= '_day';
        }

        return null !== $qualifier ? $this->translator->trans('date.' . $qualifier, ['%date%' => $text, '%end%' => (string) $end], 'genealogy', $locale) : $text;
    }

    // What an event is, as its line names it: the type of a custom event, translated when Gramps wrote one of its own, the kind of any other
    #[AsTwigFilter('genealogy_event_label')]
    public function label(Event $event): string
    {
        $type = $event->getType();
        if (null === $type || !\in_array($event->getKind(), ['EVEN', 'FACT'], true)) {
            return $this->translator->trans('event.' . $event->getKind(), [], 'genealogy');
        }
        $key = self::GRAMPS_TYPES[$type] ?? null;

        return null !== $key ? $this->translator->trans('event_type.' . $key, [], 'genealogy') : $type;
    }

    // What another name of a person is, a kind the software names in its own words shown as written
    /** @param array{type: ?string, givenNames: string, surname: string} $name */
    #[AsTwigFilter('genealogy_name_label')]
    public function nameLabel(array $name): string
    {
        $type = $name['type'] ?? 'other';

        return 'other' === $type || \in_array($type, RecordMapper::NAME_TYPES, true) ? $this->translator->trans('name_type.' . $type, [], 'genealogy') : $type;
    }

    // Another name of a person written as their first one, the surname in capitals
    /** @param array{type: ?string, givenNames: string, surname: string} $name */
    #[AsTwigFilter('genealogy_written_name')]
    public function otherName(array $name): string
    {
        return Person::writtenName($name['givenNames'], $name['surname']);
    }

    // The day and month of an event the agenda holds, "26 December", null for any other, whose date leads nowhere
    #[AsTwigFilter('genealogy_agenda_day')]
    public function agendaDay(Event $event): ?string
    {
        return TreeCalendar::holds($event) ? self::format($event, 'MMMMd', $this->translator->getLocale()) : null;
    }

    // The day and month of any date, "26 December", as the visitor's language writes them
    #[AsTwigFilter('genealogy_day')]
    public function day(\DateTimeInterface $date): string
    {
        $locale = $this->translator->getLocale();

        return (string) \IntlDateFormatter::formatObject($date, self::pattern('MMMMd', $locale), $locale);
    }

    // The life of a person in the order it was lived, read inside the cached sheet only, the events of every relative being queried for it
    /**
     * @param list<array{spouse: ?Person, family: Family}> $unions
     *
     * @return array{lines: list<array<string, mixed>>, others: list<array<string, mixed>>}
     */
    #[AsTwigFunction('genealogy_life')]
    public function life(Person $person, array $unions): array
    {
        return LifeLine::of($person, $unions);
    }

    // A life span, each date as far as it is known and marked as the GEDCOM qualifies it, the same as on the charts: "26/12/1922 – 2006", "v. 04/1970", "? – 1850" for a death known without the birth
    #[AsTwigFilter('genealogy_years')]
    public function years(Person $person): string
    {
        return EventActs::lifeSpan($person, EventActs::translator($this->translator));
    }

    // What follows a person's name everywhere: their life span and their id
    #[AsTwigFilter('genealogy_details')]
    public function details(Person $person): string
    {
        return EventActs::details($person, EventActs::translator($this->translator));
    }

    // A month without its day in Polish, in the case the word before it asks for: "około grudnia", "po grudniu", "przed grudniem"
    private static function polishMonth(Event $event, ?string $qualifier): string
    {
        return match ($qualifier) {
            'after', 'between_open' => self::POLISH_LOCATIVE[$event->getMonth() - 1],
            'before', 'between' => self::POLISH_INSTRUMENTAL[$event->getMonth() - 1],
            'about', 'estimated', 'from', 'from_open', 'to' => self::format($event, 'MMMM', 'pl', 'MMMM'),
            default => self::format($event, 'LLLL', 'pl', 'LLLL'),
        };
    }

    // The date of an event, whose year and month are known, holding the parts a skeleton of ICU names
    private static function format(Event $event, string $skeleton, string $locale, ?string $pattern = null): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', self::gregorian(), $pattern ?? self::pattern($skeleton, $locale));

        return (string) $formatter->format(new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $event->getYear(), $event->getMonth(), $event->getDay() ?? 1), new \DateTimeZone('UTC')));
    }

    // The order, dots and small words each language puts between the parts of a date, English keeping the day first, kept as ICU is slow to give them
    private static function pattern(string $skeleton, string $locale): string
    {
        return self::$patterns[$locale . $skeleton] ??= (string) new \IntlDatePatternGenerator('en' === $locale ? 'en_GB' : $locale)->getBestPattern($skeleton);
    }

    // A Gregorian calendar back to the earliest date, as GEDCOM dates are: ICU's own switches to the Julian one before October 1582, ten days off
    private static function gregorian(): \IntlGregorianCalendar
    {
        $calendar = \IntlGregorianCalendar::createFromDate(2000, 0, 1);
        $calendar->setTimeZone('UTC');
        $calendar->setGregorianChange(-PHP_FLOAT_MAX);

        return $calendar;
    }
}
