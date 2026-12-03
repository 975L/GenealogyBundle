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

// The records attesting the dates the trees show: an event is attested when one of its citations carries the scan of the record, which the tick beside its year leads to; the birth read in a christening or baptism, the death in a burial, when the life has no such event of its own
class EventActs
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

    // The year of a date of a record, null when none is known
    public static function year(Person | Family $record, string $date): ?int
    {
        return self::event($record, self::KINDS[$date])?->getYear();
    }

    // The address of the scanned record attesting a date of a record (birth, death, marriage, divorce), absolute for a PDF read away from the site; null when no citation of its event carries a scan the tree holds
    public function url(Person | Family $record, string $date, bool $absolute = false): ?string
    {
        $event = self::event($record, self::KINDS[$date]);
        foreach ($event?->getCitations() ?? [] as $citation) {
            $path = $this->paths()[$citation['media'] ?? ''] ?? null;
            if (null !== $path && '' !== $path) {
                return $this->address($path, $absolute);
            }
        }

        return null;
    }

    // A scan shown on its document page, with its transcription and people, when it stands in a folder of the media folder, the file itself otherwise
    private function address(string $path, bool $absolute): string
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
