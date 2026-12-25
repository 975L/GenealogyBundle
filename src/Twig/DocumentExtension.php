<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// The folders of documents and the saves, for the blocks placing them on any page, and the size of a file as a member reads it
class DocumentExtension
{
    // The formats of genealogy saves whose use the bundle tells, each named by a translation key of its own
    public const array FORMATS = ['ged', 'gramps', 'gpkg', 'csv', 'vcs'];

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly TranslatorInterface $translator,
        private readonly DocumentLibrary $documentLibrary,
    ) {
    }

    // The first folders of documents, for the block « Documents » to open each of them
    /** @return list<string> */
    #[AsTwigFunction('genealogy_document_folders')]
    public function folders(): array
    {
        return $this->documentLibrary->children();
    }

    // The name a folder is shown under: its own without those above it, a label for the media folder itself
    #[AsTwigFilter('genealogy_document_folder_name')]
    public function folderName(string $folder): string
    {
        return DocumentLibrary::ROOT === $folder ? $this->translator->trans('label.genealogy_documents_root', [], 'genealogy') : basename($folder);
    }

    // The folders to go through to one, itself last
    /** @return list<string> */
    #[AsTwigFilter('genealogy_document_trail')]
    public function trail(string $folder): array
    {
        $parts = explode('/', $folder);

        return array_map(static fn (int $depth): string => implode('/', \array_slice($parts, 0, $depth)), range(1, \count($parts)));
    }

    // The path in the media folder of a document of a folder
    #[AsTwigFunction('genealogy_document_path')]
    public function path(string $folder, string $name): string
    {
        return DocumentLibrary::path($folder, $name);
    }

    /** @return list<\SplFileInfo> */
    #[AsTwigFunction('genealogy_exports')]
    public function exports(): array
    {
        return $this->mediaFiles->exports();
    }

    // Whether a media of the tree has a transcription, in the genealogy software or beside its file
    #[AsTwigFunction('genealogy_transcribed')]
    public function transcribed(string $path): bool
    {
        return null !== $this->documentLibrary->transcriptionOf($path);
    }

    // What a save is for, read from its format, null for a format the bundle does not know
    #[AsTwigFilter('genealogy_export_use')]
    public function exportUse(\SplFileInfo $file): ?string
    {
        $format = strtolower($file->getExtension());

        return \in_array($format, self::FORMATS, true) ? $this->translator->trans('label.genealogy_export_' . $format, [], 'genealogy') : null;
    }

    // A size in bytes in the largest unit under 1024 of it, with one decimal past the bytes, written as the language writes numbers and units
    #[AsTwigFilter('genealogy_file_size')]
    public function fileSize(int | float | false $bytes): string
    {
        $units = explode('|', $this->translator->trans('label.genealogy_file_size_units', [], 'genealogy'));
        $bytes = max(0, (float) $bytes);
        $power = (int) min($bytes > 0 ? floor(log($bytes, 1024)) : 0, \count($units) - 1);
        $formatter = new \NumberFormatter($this->translator->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 0 === $power ? 0 : 1);

        return $formatter->format($bytes / 1024 ** $power) . ' ' . $units[$power];
    }
}
