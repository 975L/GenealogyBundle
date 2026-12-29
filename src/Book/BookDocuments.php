<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Service\SheetReferences;
use Doctrine\ORM\EntityManagerInterface;

// What the sheet of a book holds beside the life: the sources the person and their unions are read in, and every photo and record of them, a record followed by its transcription
class BookDocuments
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ThumbnailStore $thumbnailStore,
        private readonly DocumentLibrary $documentLibrary,
        private readonly SheetReferences $sheetReferences,
    ) {
    }

    // The citations of the person, their events, their unions and the events of those, each source and page once with their different notes; the note of a citation written only when it carries no scan, whose transcription the record already gives
    /**
     * @param list<Family> $families
     *
     * @return list<array{source: ?string, page: ?string, note: ?string}>
     */
    public function sources(Person $person, array $families): array
    {
        $sources = $this->sheetReferences->sources($person, $families);
        $entries = [];
        foreach ($this->citations($person, $families) as $citation) {
            $source = $sources[$citation['source']] ?? null;
            $title = null !== $source ? implode(', ', array_filter([(string) $source, $source->getPublication()])) : null;
            $key = ($title ?? '') . '|' . ($citation['page'] ?? '');
            $entries[$key] ??= ['source' => $title, 'page' => $citation['page'] ?? null, 'notes' => []];
            $note = \is_string($citation['media'] ?? null) ? null : trim((string) ($citation['note'] ?? ''));
            if (null !== $note && '' !== $note && !\in_array($note, $entries[$key]['notes'], true)) {
                $entries[$key]['notes'][] = $note;
            }
        }

        return array_values(array_map(static fn (array $entry): array => [
            'source' => $entry['source'],
            'page' => $entry['page'],
            'note' => [] !== $entry['notes'] ? implode("\n\n", $entry['notes']) : null,
        ], $entries));
    }

    // The photos and records of the person, of their unions and those their citations carry as scans; the files of one record (its pages, its PDF) sharing one entry by their transcription, a PDF drawn only for a record having no picture
    /**
     * @param list<Family> $families
     *
     * @return list<array{title: string, thumbnails: list<string>, transcription: ?string}>
     */
    public function media(Person $person, array $families): array
    {
        $entries = [];
        foreach ($this->allMedia($person, $families) as $item) {
            $transcription = $this->documentLibrary->transcriptionOf($item->getPath());
            $key = $transcription ?? TranscriptionIndex::base($item->getPath());
            $entries[$key] ??= ['title' => (string) $item, 'pictures' => [], 'pdfs' => [], 'transcription' => $transcription];
            $thumbnail = $this->thumbnailStore->get($item->getPath(), ThumbnailStore::FOR_BOOK);
            if (null !== $thumbnail) {
                $entries[$key]['pdf' === $item->getExtension() ? 'pdfs' : 'pictures'][] = basename($thumbnail);
            }
        }

        return array_values(array_map(static fn (array $entry): array => [
            'title' => $entry['title'],
            'thumbnails' => [] !== $entry['pictures'] ? $entry['pictures'] : $entry['pdfs'],
            'transcription' => $entry['transcription'],
        ], $entries));
    }

    // Every citation of the person, their events, their unions and the events of those
    /**
     * @param list<Family> $families
     *
     * @return list<array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool, media?: ?string, otherMedia?: list<string>}>
     */
    private function citations(Person $person, array $families): array
    {
        $cited = [$person, ...$person->getEvents()->toArray()];
        foreach ($families as $family) {
            array_push($cited, $family, ...$family->getEvents()->toArray());
        }

        return array_merge([], ...array_map(static fn (Person | Family | Event $record): array => $record->getCitations(), $cited));
    }

    // The media of the person, of their unions and the scans their citations carry, each once, in that order
    /**
     * @param list<Family> $families
     *
     * @return list<Media>
     */
    public function allMedia(Person $person, array $families): array
    {
        $media = [...$person->getMedia()->toArray(), ...array_merge([], ...array_map(static fn (Family $family): array => $family->getMedia()->toArray(), $families))];
        $scans = array_values(array_filter(array_map(static fn (array $citation): ?string => \is_string($citation['media'] ?? null) ? $citation['media'] : null, $this->citations($person, $families))));
        if ([] !== $scans) {
            array_push($media, ...$this->entityManager->getRepository(Media::class)->findBy(['xref' => $scans], ['xref' => 'ASC']));
        }

        $unique = [];
        foreach ($media as $item) {
            $unique[$item->getXref()] ??= $item;
        }

        return array_values($unique);
    }
}
