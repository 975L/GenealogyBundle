<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

// The transcriptions written in the genealogy software, read once a request: the note of a media, else the note of a citation carrying it as its scan; kept by the path of the file without its extension, the scan and the PDF of one record sharing it, a media without file never kept
class TranscriptionIndex
{
    // The records a citation note may be written on
    private const array CITED = [Event::class, Person::class, Family::class];

    /** @var array<string, string>|null */
    private ?array $notes = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The path of a file of the media folder without its extension, "Records/item-1" for "Records/item-1.jpg"
    public static function base(string $path): string
    {
        $directory = pathinfo($path, PATHINFO_DIRNAME);

        return ('.' !== $directory ? $directory . '/' : '') . pathinfo($path, PATHINFO_FILENAME);
    }

    // The transcription the genealogy software holds for a file, by its path without extension, null for none
    public function of(string $base): ?string
    {
        return $this->notes()[$base] ?? null;
    }

    /** @return array<string, string> */
    private function notes(): array
    {
        if (null !== $this->notes) {
            return $this->notes;
        }

        /** @var list<array{xref: string, path: string, note: ?string}> $media */
        $media = $this->entityManager->createQueryBuilder()->select('m.xref', 'm.path', 'm.note')->from(Media::class, 'm')->getQuery()->getArrayResult();
        $paths = array_column($media, 'path', 'xref');

        // The note of the media itself first, then the first citation note naming it as its scan
        $notes = [];
        foreach ($media as $item) {
            $note = trim((string) $item['note']);
            if ('' !== $note && '' !== $item['path']) {
                $notes[self::base($item['path'])] = $note;
            }
        }
        foreach ($this->citationNotes() as $xref => $note) {
            if (isset($paths[$xref]) && '' !== $paths[$xref]) {
                $notes[self::base($paths[$xref])] ??= $note;
            }
        }

        return $this->notes = $notes;
    }

    // The note of each citation carrying a scan, by the id of that scan, the first one found kept
    /** @return array<string, string> */
    private function citationNotes(): array
    {
        $notes = [];
        foreach (self::CITED as $class) {
            /** @var list<array{citations: ?list<array<string, mixed>>}> $rows */
            $rows = $this->entityManager->createQueryBuilder()->select('r.citations')->from($class, 'r')->where('r.citations LIKE :note')->setParameter('note', '%"note":"%')->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                foreach ($row['citations'] ?? [] as $citation) {
                    $note = trim((string) ($citation['note'] ?? ''));
                    if (\is_string($citation['media'] ?? null) && '' !== $note) {
                        $notes[$citation['media']] ??= $note;
                    }
                }
            }
        }

        return $notes;
    }
}
