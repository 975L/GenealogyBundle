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
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Service\TreeStateInterface;
use Doctrine\ORM\EntityManagerInterface;

// Transcriptions from media notes or citation notes, read once per request, keyed by path without extension
class TranscriptionIndex implements TreeStateInterface
{
    // The records a citation note may be written on
    private const array CITED = [Event::class, Person::class, Family::class];

    /** @var array<string, string>|null */
    private ?array $notes = null;

    /** @var array<string, string> */
    private array $paths = [];

    /** @var array<string, list<array<string, mixed>>>|null */
    private ?array $cited = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Forgets the notes and citations read, for another tree read within the same process
    public function reset(): void
    {
        $this->notes = null;
        $this->paths = [];
        $this->cited = null;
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

    // First citation carrying a file as scan with its source, a filename-only tie used only if none names a source
    /** @return array{citation: array<string, mixed>, source: ?Source}|null */
    public function citationOf(string $base): ?array
    {
        $this->notes();
        $xref = array_find_key($this->cited(), fn (array $citations, string $xref): bool => '' !== ($this->paths[$xref] ?? '') && $base === self::base($this->paths[$xref]));
        if (null === $xref) {
            return null;
        }
        $citations = $this->cited()[$xref];
        $citation = array_find($citations, static fn (array $citation): bool => '' !== ($citation['source'] ?? '')) ?? $citations[0];
        $source = \is_string($citation['source'] ?? null) ? $this->entityManager->getRepository(Source::class)->findOneBy(['xref' => $citation['source']]) : null;

        return ['citation' => $citation, 'source' => $source];
    }

    /** @return array<string, string> */
    private function notes(): array
    {
        if (null !== $this->notes) {
            return $this->notes;
        }

        /** @var list<array{xref: string, path: string, note: ?string}> $media */
        $media = $this->entityManager->createQueryBuilder()->select('m.xref', 'm.path', 'm.note')->from(Media::class, 'm')->getQuery()->getArrayResult();
        $paths = $this->paths = array_column($media, 'path', 'xref');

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
        foreach ($this->cited() as $xref => $citations) {
            $note = array_find(array_map(static fn (array $citation): string => trim((string) ($citation['note'] ?? '')), $citations), static fn (string $note): bool => '' !== $note);
            if (null !== $note) {
                $notes[$xref] = $note;
            }
        }

        return $notes;
    }

    // The citations carrying a scan, by the id of that scan, in the order they are read, those it only comes after another scan of last
    /** @return array<string, list<array<string, mixed>>> */
    private function cited(): array
    {
        if (null !== $this->cited) {
            return $this->cited;
        }
        $cited = [];
        $others = [];
        foreach (self::CITED as $class) {
            /** @var list<array{citations: ?list<array<string, mixed>>}> $rows */
            $rows = $this->entityManager->createQueryBuilder()->select('r.citations')->from($class, 'r')->where('r.citations LIKE :media')->setParameter('media', '%"media":"%')->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                foreach ($row['citations'] ?? [] as $citation) {
                    if (\is_string($citation['media'] ?? null)) {
                        $cited[$citation['media']][] = $citation;
                    }
                    foreach ($citation['otherMedia'] ?? [] as $xref) {
                        $others[$xref][] = $citation;
                    }
                }
            }
        }
        foreach ($others as $xref => $citations) {
            $cited[$xref] = [...$cited[$xref] ?? [], ...$citations];
        }

        return $this->cited = $cited;
    }
}
