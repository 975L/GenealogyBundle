<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Service\SearchText;
use c975L\GenealogyBundle\Service\TreeStateInterface;

// The documents of the media folder as members browse them: each folder right under it holding documents is a shelf, whatever the GEDCOM says of them
class DocumentLibrary implements TreeStateInterface
{
    /** @var list<string>|null */
    private ?array $folders = null;

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly ?TranscriptionIndex $transcriptionIndex = null,
    ) {
    }

    // Forgets the folders listed, for another tree read within the same process
    public function reset(): void
    {
        $this->folders = null;
    }

    // The folders holding at least one document, in name order; a folder holding only folders (thumbnails drawn by another tool) is none
    /** @return list<string> */
    public function folders(): array
    {
        if (null !== $this->folders) {
            return $this->folders;
        }

        $folders = [];
        foreach (MediaFiles::entries($this->mediaFiles->getFolder()) as $entry) {
            if ($entry->isDir() && !str_starts_with($entry->getFilename(), '.') && [] !== $this->filesIn($entry->getPathname())) {
                $folders[] = $entry->getFilename();
            }
        }
        natcasesort($folders);

        return $this->folders = array_values($folders);
    }

    // The folder an address names, written in any case, null when it is not one of the folders: nothing else ever reaches the disk
    public function folder(string $name): ?string
    {
        foreach ($this->folders() as $folder) {
            if (0 === strcasecmp($folder, $name)) {
                return $folder;
            }
        }

        return null;
    }

    // The documents of a folder, in name order
    /** @return list<\SplFileInfo> */
    public function files(string $folder): array
    {
        $folder = $this->folder($folder);

        return null !== $folder ? $this->filesIn($this->mediaFiles->getFolder() . '/' . $folder) : [];
    }

    // The documents whose name holds every word of the query, whatever their accents or case, in one folder or in all of them, each with its folder; then those whose transcription holds them, so that a name found is never pushed out of a capped list by the records merely mentioning it
    /** @return list<array{folder: string, file: \SplFileInfo}> */
    public function search(string $query, ?string $folder = null): array
    {
        $terms = SearchText::terms($query);
        if ([] === $terms) {
            return [];
        }

        $named = [];
        $transcribed = [];
        foreach (null !== $folder ? array_filter([$this->folder($folder)]) : $this->folders() as $name) {
            foreach ($this->files($name) as $file) {
                if (SearchText::matches($file->getFilename(), $terms)) {
                    $named[] = ['folder' => $name, 'file' => $file];
                } elseif (SearchText::matches((string) $this->transcription($name, $file->getFilename()), $terms)) {
                    $transcribed[] = ['folder' => $name, 'file' => $file];
                }
            }
        }

        return [...$named, ...$transcribed];
    }

    // A document of a folder, else the one bearing that name with the ids of its people, else the same document kept in another format, so that an address printed before still opens it, null when the folder holds no such document
    public function file(string $folder, string $name): ?\SplFileInfo
    {
        $files = $this->files($folder);
        $found = self::named($files, $name);
        if (null !== $found || !\in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ThumbnailStore::EXTENSIONS, true)) {
            return $found;
        }

        // Only the address of a document is looked for in another format, never the one of the text file beside it
        foreach (array_unique(array_map(static fn (\SplFileInfo $file): string => $file->getExtension(), $files)) as $extension) {
            $found ??= self::named($files, pathinfo($name, PATHINFO_FILENAME) . '.' . $extension);
        }

        return $found;
    }

    // The file bearing a name, else the one bearing it with the ids of its people, null when none does
    /** @param list<\SplFileInfo> $files */
    private static function named(array $files, string $name): ?\SplFileInfo
    {
        return array_find($files, static fn (\SplFileInfo $file): bool => $name === $file->getFilename())
            ?? array_find($files, static fn (\SplFileInfo $file): bool => MediaFiles::isIdentified($file->getFilename(), $name));
    }

    // The transcription of a document: the one the genealogy software holds for it (see TranscriptionIndex), else the one written beside it in a text file of the same name; a second scan of it (its name holding one more "-part") shares the one of the first when it has none of its own
    public function transcription(string $folder, string $name): ?string
    {
        $folder = $this->folder($folder);
        if (null === $folder) {
            return null;
        }

        foreach (self::sharing(pathinfo($name, PATHINFO_FILENAME)) as $candidate) {
            $text = $this->transcriptionIndex?->of($folder . '/' . $candidate) ?? $this->textBeside($folder, $candidate);
            if (null !== $text) {
                return $text;
            }
        }

        return null;
    }

    // The citation of the genealogy software carrying a document as its scan, with the source it cites, shared as its transcription is; null when none does
    /** @return array{citation: array<string, mixed>, source: ?Source}|null */
    public function citation(string $folder, string $name): ?array
    {
        $folder = $this->folder($folder);
        if (null === $folder || null === $this->transcriptionIndex) {
            return null;
        }

        foreach (self::sharing(pathinfo($name, PATHINFO_FILENAME)) as $candidate) {
            $citation = $this->transcriptionIndex->citationOf($folder . '/' . $candidate);
            if (null !== $citation) {
                return $citation;
            }
        }

        return null;
    }

    // The names a document may share its transcription under, its own first, then without its last "-part"; the ids closing a name ("Item-Record-Verso-I1-I2") kept after it
    /** @return list<string> */
    private static function sharing(string $base): array
    {
        preg_match('/^(.+?)((?:-[A-Z]\d+)*)$/', $base, $matches);
        $name = (string) preg_replace('/-[^-]+$/', '', $matches[1] ?? $base);

        return array_values(array_unique([$base, $name . ($matches[2] ?? ''), $name]));
    }

    // The transcription of a media by its path in the media folder, the software's alone for a file standing out of the folders, null for a media without file
    public function transcriptionOf(string $path): ?string
    {
        if ('' === $path) {
            return null;
        }
        $parts = explode('/', $path);

        return 2 === \count($parts) && null !== $this->folder($parts[0]) ? $this->transcription($parts[0], $parts[1]) : $this->transcriptionIndex?->of(TranscriptionIndex::base($path));
    }

    // The text file written beside a document, in UTF-8 whatever the editor saved it in, null when there is none or it is empty
    private function textBeside(string $folder, string $base): ?string
    {
        $file = MediaFiles::resolveIn($this->mediaFiles->getFolder() . '/' . $folder, $base . '.txt');

        return null !== $file ? (trim(GedcomParser::toUtf8((string) file_get_contents($file))) ?: null) : null;
    }

    // The documents right in a folder, the files a thumbnail can be drawn of, an svg able to carry a script never among them
    /** @return list<\SplFileInfo> */
    private function filesIn(string $folder): array
    {
        return MediaFiles::filesOf($folder, ThumbnailStore::EXTENSIONS);
    }
}
