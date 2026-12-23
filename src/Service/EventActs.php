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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The records attesting the dates the trees show: an event is attested when one of its citations carries the scan of the record, which the tick beside its year leads to; the birth read in a christening or baptism, the death in a burial, when the life has no such event of its own
class EventActs implements TreeStateInterface
{
    // The events each date is read in, in the order they are tried, as the life span is
    public const array KINDS = [
        'birth' => ['BIRT', 'CHR', 'BAPM'],
        'death' => ['DEAT', 'BURI', 'CREM'],
        'marriage' => ['MARR'],
        'divorce' => ['DIV'],
    ];

    // The path of every media of the tree by its id, read once
    /** @var array<string, string>|null */
    private ?array $paths = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // Forgets the media paths read, for another tree read within the same process
    public function reset(): void
    {
        $this->paths = null;
    }

    // The first event of a record of one of these kinds holding a year, the one its date is read in
    /** @param list<string> $kinds */
    public static function event(Person | Family $record, array $kinds): ?Event
    {
        foreach ($kinds as $kind) {
            foreach ($record->getEvents() as $event) {
                if ($kind === $event->getKind() && null !== $event->getYear()) {
                    return $event;
                }
            }
        }

        return null;
    }

    // The translator the dates are written with, a text of the bundle in the reader's language
    /** @return \Closure(string, array<string, int|string>): string */
    public static function translator(TranslatorInterface $translator): \Closure
    {
        return static fn (string $id, array $parameters = []): string => $translator->trans($id, $parameters, 'genealogy');
    }

    // The qualifier a date is told with, "between" and "from" without their closing year becoming "between_open" and "from_open"
    public static function qualifier(?string $qualifier, ?int $end): ?string
    {
        return null !== $qualifier && null === $end && \in_array($qualifier, ['between', 'from'], true) ? $qualifier . '_open' : $qualifier;
    }

    // A date as the trees, the wheel and the lists print it, from a person's sheet (Event::getDateKey()): DD/MM/YYYY, MM/YYYY or the year as far as it is known, the year alone when $full is false, marked as the GEDCOM qualifies it ("v. 1850", "1850/1860"); null for no date
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function format(?string $key, \Closure $trans, bool $full = true): ?string
    {
        if (null === $key || '' === $key) {
            return null;
        }

        $words = explode(' ', $key);
        $qualifier = ctype_digit($words[0][0]) ? null : array_shift($words);
        $parts = explode('-', $words[0]);
        $year = (string) (int) $parts[0];
        $text = $full ? implode('/', [...array_reverse(\array_slice($parts, 1)), $year]) : $year;
        $end = isset($words[1]) ? (int) $words[1] : null;
        $qualifier = self::qualifier($qualifier, $end);

        return null !== $qualifier ? $trans('date_short.' . $qualifier, ['%date%' => $text, '%end%' => (string) $end]) : $text;
    }

    // A date of a record (birth, death, marriage, divorce) as format() writes it, null when none is known
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function date(Person | Family $record, string $date, \Closure $trans): ?string
    {
        return self::format(self::event($record, self::KINDS[$date])?->getDateKey(), $trans);
    }

    // The birth or the death of a person as kept on their sheet at import, as format() writes it, the year when only the year is kept
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function lifeDate(Person $person, string $date, \Closure $trans, bool $full = true): ?string
    {
        [$key, $year] = 'birth' === $date ? [$person->getBirthDate(), $person->getBirthYear()] : [$person->getDeathDate(), $person->getDeathYear()];

        return self::format($key ?? (null !== $year ? (string) $year : null), $trans, $full);
    }

    // What every page and document writes after a person's name: their life span and their id, "31/01/1970 – 2044 · I0001"; the years alone when $full is false
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function details(Person $person, \Closure $trans, bool $full = true): string
    {
        return implode(' · ', array_filter([self::lifeSpan($person, $trans, $full), $person->getReference()], static fn (string $part): bool => '' !== $part));
    }

    // The life span of the charts, "?" for an unknown birth when the death is known; the years alone when $full is false, for the room a narrow sector leaves
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function lifeSpan(Person $person, \Closure $trans, bool $full = true): string
    {
        $birth = self::lifeDate($person, 'birth', $trans, $full);
        $death = self::lifeDate($person, 'death', $trans, $full);
        if (null === $death) {
            return $birth ?? '';
        }

        return ($birth ?? '?') . ($full ? ' – ' : '–') . $death;
    }

    // The dates of a union, its marriage then its divorce, empty when neither is known
    /** @param \Closure(string, array<string, int|string>): string $trans */
    public static function unionDates(Family $family, \Closure $trans): string
    {
        $marriage = self::date($family, 'marriage', $trans);
        $divorce = self::date($family, 'divorce', $trans);

        return null === $marriage && null === $divorce ? '' : ($marriage ?? '?') . (null !== $divorce ? ' – ' . $divorce : '');
    }

    // The address of the scanned record attesting a date of a record (birth, death, marriage, divorce), absolute for a PDF read away from the site; null when no citation of its event carries a scan the tree holds
    public function url(Person | Family $record, string $date, bool $absolute = false): ?string
    {
        $event = self::event($record, self::KINDS[$date]);
        foreach ($event?->getCitations() ?? [] as $citation) {
            $url = $this->mediaUrl($citation['media'] ?? null, $absolute);
            if (null !== $url) {
                return $url;
            }
        }

        return null;
    }

    // The address of a media of the tree by its id, the scan a citation carries; null when the tree holds no file of that id
    private function mediaUrl(?string $xref, bool $absolute = false): ?string
    {
        $path = $this->paths()[$xref ?? ''] ?? null;

        return null !== $path && '' !== $path ? $this->address($path, $absolute) : null;
    }

    // The document page of a media of the tree by its id, null when the tree holds no file of that id or it stands out of the folders, its file then having no page to hold a transcription
    public function documentUrl(?string $xref): ?string
    {
        $path = $this->paths()[$xref ?? ''] ?? null;

        return null !== $path && 2 === \count(explode('/', $path)) ? $this->address($path) : null;
    }

    // A scan shown on its document page, with its transcription and people, when it stands in a folder of the media folder, the file itself otherwise
    public function address(string $path, bool $absolute = false): string
    {
        $parts = explode('/', $path);
        $reference = $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH;

        return 2 === \count($parts)
            ? $this->urlGenerator->generate('genealogy_document', ['folder' => mb_strtolower($parts[0]), 'name' => $parts[1]], $reference)
            : $this->urlGenerator->generate('genealogy_media_file', ['path' => $path], $reference);
    }

    /** @return array<string, string> */
    private function paths(): array
    {
        if (null === $this->paths) {
            /** @var list<array{xref: string, path: string}> $rows */
            $rows = $this->entityManager->createQueryBuilder()->select('m.xref', 'm.path')->from(Media::class, 'm')->getQuery()->getArrayResult();
            $this->paths = array_column($rows, 'path', 'xref');
        }

        return $this->paths;
    }
}
