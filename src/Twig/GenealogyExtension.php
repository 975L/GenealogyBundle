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
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

// How the pages write what the tree holds: a date in the reader's language whatever the GEDCOM wrote, a life span
class GenealogyExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    // An event's date in words, "about 1850", "26 December 1922", the text of the GEDCOM when it names no Gregorian year
    #[AsTwigFilter('genealogy_date')]
    public function date(Event $event, ?string $locale = null): string
    {
        if (null === $event->getYear()) {
            return (string) $event->getDateRaw();
        }

        $locale ??= $this->translator->getLocale();
        $text = (string) $event->getYear();
        if (null !== $event->getMonth()) {
            $pattern = null !== $event->getDay() ? 'd MMMM y' : 'MMMM y';
            $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', self::gregorian(), $pattern);
            $text = (string) $formatter->format(new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $event->getYear(), $event->getMonth(), $event->getDay() ?? 1), new \DateTimeZone('UTC')));
        }

        // A range names its closing year, read again from the date as written since only its opening is stored
        $end = GedcomDate::parse($event->getDateRaw())?->endYear;
        $qualifier = $event->getQualifier();
        if (null !== $qualifier && null === $end && \in_array($qualifier, ['between', 'from'], true)) {
            $qualifier .= '_open';
        }

        return null !== $qualifier ? $this->translator->trans('date.' . $qualifier, ['%date%' => $text, '%end%' => (string) $end], 'genealogy', $locale) : $text;
    }

    // A life span, "1922 – 2006", "1970", "† 1850" for a death known without the birth
    #[AsTwigFilter('genealogy_years')]
    public function years(Person $person): string
    {
        $birth = $person->getBirthYear();
        $death = $person->getDeathYear();

        return match (true) {
            null !== $birth && null !== $death => $birth . ' – ' . $death,
            null !== $birth => (string) $birth,
            null !== $death => '† ' . $death,
            default => '',
        };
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
