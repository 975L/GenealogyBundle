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

// The documents of the media folder as members browse them, folder by folder whatever their depth, whatever the GEDCOM says of them; a folder is named by its path in the media folder ("Export/Records"), the media folder itself by ROOT, a name no folder right under it may then bear
class DocumentLibrary implements TreeStateInterface
{
    // The name of the media folder itself among the folders, for the documents standing in none, one an address can hold
    public const string ROOT = '-';

    /** @var list<string>|null */
    private ?array $folders = null;

    /** @var array<string, string>|null */
    private ?array $names = null;

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly ?TranscriptionIndex $transcriptionIndex = null,
    ) {
    }

    // Forgets the folders listed, for another tree read within the same process
    public function reset(): void
    {
        $this->folders = null;
        $this->names = null;
    }

    // The path in the media folder of a document of a folder
    public static function path(string $folder, string $name): string
    {
        return self::ROOT === $folder ? $name : $folder . '/' . $name;
    }

    // The folder and name of a document by its path in the media folder, null for a file no folder lists: one of another kind, or hidden
    /** @return array{folder: string, name: string}|null */
    public static function split(string $path): ?array
    {
        if (str_contains('/' . $path, '/.') || !\in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ThumbnailStore::EXTENSIONS, true)) {
            return null;
        }
        $name = basename($path);

        return ['folder' => $name === $path ? self::ROOT : substr($path, 0, -\strlen($name) - 1), 'name' => $name];
    }

    // The folders holding at least one document themselves, in name order, the media folder last
    /** @return list<string> */
    public function folders(): array
    {
        if (null !== $this->folders) {
            return $this->folders;
        }

        $folders = $this->foldersUnder('');
        natcasesort($folders);

        return $this->folders = [...array_values($folders), ...([] !== $this->filesIn(self::ROOT) ? [self::ROOT] : [])];
    }

    // The folders right under one, or right under the media folder with its own documents last, each leading to at least one document
    /** @return list<string> */
    public function children(?string $folder = null): array
    {
        $parent = null !== $folder ? $this->folder($folder) : '';
        if (null === $parent || self::ROOT === $parent) {
            return [];
        }

        $children = [];
        foreach ($this->folders() as $name) {
            if ('' === $parent || str_starts_with($name, $parent . '/')) {
                $children[] = implode('/', \array_slice(explode('/', $name), 0, '' === $parent ? 1 : substr_count($parent, '/') + 2));
            }
        }

        return array_values(array_unique($children));
    }

    // The folder an address names, written in any case, null when no document stands in it nor under it: nothing else ever reaches the disk
    public function folder(string $name): ?string
    {
        return $this->names()[$name] ?? $this->names()[mb_strtolower($name)] ?? null;
    }

    // Every folder leading to a document by its name, then by its name in lower case, two folders told apart by their case alone each keeping its own
    /** @return array<string, string> */
    private function names(): array
    {
        if (null !== $this->names) {
            return $this->names;
        }

        $names = [];
        foreach ($this->folders() as $folder) {
            for ($path = $folder; '.' !== $path; $path = \dirname($path)) {
                $names[$path] = $path;
            }
        }
        foreach ($names as $path) {
            $names[mb_strtolower($path)] ??= $path;
        }

        return $this->names = $names;
    }

    // The documents of a folder, in name order
    /** @return list<\SplFileInfo> */
    public function files(string $folder): array
    {
        $folder = $this->folder($folder);

        return null !== $folder ? $this->filesIn($folder) : [];
    }

    // The documents whose name holds every word of the query, whatever their accents or case, in one folder and those under it or in all of them, each with its folder; then those whose transcription holds them, so that a name found is never pushed out of a capped list by the records merely mentioning it
    /** @return list<array{folder: string, file: \SplFileInfo}> */
    public function search(string $query, ?string $folder = null): array
    {
        $terms = SearchText::terms($query);
        if ([] === $terms) {
            return [];
        }

        $named = [];
        $transcribed = [];
        $within = null !== $folder ? $this->folder($folder) ?? '' : null;
        foreach ($this->folders() as $name) {
            if (null !== $within && $name !== $within && !str_starts_with($name, $within . '/')) {
                continue;
            }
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
            $text = $this->transcriptionIndex?->of(self::path($folder, $candidate)) ?? $this->textBeside($folder, $candidate);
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
            $citation = $this->transcriptionIndex->citationOf(self::path($folder, $candidate));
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

    // The transcription of a media by its path in the media folder, the software's alone for a file the documents do not list, null for a media without file
    public function transcriptionOf(string $path): ?string
    {
        if ('' === $path) {
            return null;
        }
        $document = self::split($path);

        return null !== $document && null !== $this->folder($document['folder']) ? $this->transcription($document['folder'], $document['name']) : $this->transcriptionIndex?->of(TranscriptionIndex::base($path));
    }

    // The text file written beside a document, in UTF-8 whatever the editor saved it in, null when there is none or it is empty
    private function textBeside(string $folder, string $base): ?string
    {
        $file = MediaFiles::resolveIn($this->mediaFiles->getFolder(), self::path($folder, $base . '.txt'));

        return null !== $file ? (trim(GedcomParser::toUtf8((string) file_get_contents($file))) ?: null) : null;
    }

    // The folders under one, itself left out, holding documents: neither a hidden one, a link (its files are never served) nor one whose name an address cannot hold
    /** @return list<string> */
    private function foldersUnder(string $parent): array
    {
        $folders = [];
        foreach (MediaFiles::entries($this->mediaFiles->getFolder() . '/' . $parent) as $entry) {
            $name = $entry->getFilename();
            if (!$entry->isDir() || $entry->isLink() || !$entry->isReadable() || str_starts_with($name, '.') || !mb_check_encoding($name, 'UTF-8') || self::ROOT === $parent . $name) {
                continue;
            }
            $folder = $parent . $name;
            array_push($folders, ...([] !== $this->filesIn($folder) ? [$folder] : []), ...$this->foldersUnder($folder . '/'));
        }

        return $folders;
    }

    // The documents right in a folder, the files a thumbnail can be drawn of, an svg able to carry a script never among them, nor the thumbnail another tool drew of a file
    /** @return list<\SplFileInfo> */
    private function filesIn(string $folder): array
    {
        $files = MediaFiles::filesOf($this->mediaFiles->getFolder() . (self::ROOT === $folder ? '' : '/' . $folder), ThumbnailStore::EXTENSIONS);

        return array_values(array_filter($files, fn (\SplFileInfo $file): bool => !str_starts_with($file->getFilename(), '.') && mb_check_encoding($file->getFilename(), 'UTF-8') && !$this->isThumbnail(self::path($folder, $file->getFilename()))));
    }

    // Whether a file is the thumbnail another tool drew of a document, "Thumbnails/Records/item-1.jpg.webp" beside "Records/item-1.jpg"
    private function isThumbnail(string $path): bool
    {
        $parts = explode('/', substr($path, 0, -\strlen(pathinfo($path, PATHINFO_EXTENSION)) - 1));
        if (1 === \count($parts) || '' === pathinfo(end($parts), PATHINFO_EXTENSION)) {
            return false;
        }

        return array_any(array_keys(\array_slice($parts, 0, -1)), fn (int $index): bool => is_file($this->mediaFiles->getFolder() . '/' . implode('/', array_diff_key($parts, [$index => true]))));
    }
}
