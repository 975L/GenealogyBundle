<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\GenealogyBundle\Service\SearchText;

// The documents of the media folder as members browse them: each folder right under it holding documents is a shelf, whatever the GEDCOM says of them
class DocumentLibrary
{
    /** @var list<string>|null */
    private ?array $folders = null;

    public function __construct(
        private readonly MediaFiles $mediaFiles,
    ) {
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

    // The documents whose name holds every word of the query, whatever their accents or case, in one folder or in all of them, each with its folder
    /** @return list<array{folder: string, file: \SplFileInfo}> */
    public function search(string $query, ?string $folder = null): array
    {
        $terms = SearchText::terms($query);
        if ([] === $terms) {
            return [];
        }

        $found = [];
        foreach (null !== $folder ? array_filter([$this->folder($folder)]) : $this->folders() as $name) {
            foreach ($this->files($name) as $file) {
                if (SearchText::matches($file->getFilename(), $terms)) {
                    $found[] = ['folder' => $name, 'file' => $file];
                }
            }
        }

        return $found;
    }

    // A document of a folder with the names of the documents before and after it, its file null when the folder holds no such document
    /** @return array{previous: ?string, current: ?\SplFileInfo, next: ?string} */
    public function neighbours(string $folder, string $name): array
    {
        $files = $this->files($folder);
        foreach ($files as $key => $file) {
            if ($name === $file->getFilename()) {
                return [
                    'previous' => isset($files[$key - 1]) ? $files[$key - 1]->getFilename() : null,
                    'current' => $file,
                    'next' => isset($files[$key + 1]) ? $files[$key + 1]->getFilename() : null,
                ];
            }
        }

        return ['previous' => null, 'current' => null, 'next' => null];
    }

    // The transcription written beside a document in a text file of the same name; a second scan of it (its name ending with one more "-part") shares the one of the first when it has none of its own
    public function transcription(string $folder, string $name): ?string
    {
        $folder = $this->folder($folder);
        if (null === $folder) {
            return null;
        }

        $base = pathinfo($name, PATHINFO_FILENAME);
        foreach (array_unique([$base, (string) preg_replace('/-[^-]+$/', '', $base)]) as $candidate) {
            $file = MediaFiles::resolveIn($this->mediaFiles->getFolder() . '/' . $folder, $candidate . '.txt');
            if (null !== $file) {
                return trim((string) file_get_contents($file)) ?: null;
            }
        }

        return null;
    }

    // The documents right in a folder, the files a thumbnail can be drawn of, an svg able to carry a script never among them
    /** @return list<\SplFileInfo> */
    private function filesIn(string $folder): array
    {
        return MediaFiles::filesOf($folder, ThumbnailStore::EXTENSIONS);
    }
}
