<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Media;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\TreeLayout;

// The sub-folder each PDF drawn for a person, and its preview, is kept in, one per kind of document, so that no folder holds those of every kind
final class DrawingFolders
{
    // The folder the books were kept in, removed with their covers unless an application drawing them claims it
    public const string BOOKS = 'book';

    // The folders of the documents the bundle no longer draws, whose files are only waiting to be removed
    public const array RETIRED_FOLDERS = [self::BOOKS];

    // The sub-folder of each kind, in English: a file in it is named after the id of the person or of the union, then the language of a chart
    private const array FOLDERS = [
        ChartStore::WHEEL => 'wheel',
        ChartStore::WHEEL_SHEETS => 'wheel-a4',
        TreeLayout::ANCESTORS => 'ancestors',
        TreeLayout::ANCESTORS . ChartStore::SHEETS => 'ancestors-a4',
        TreeLayout::DESCENDANTS => 'descendants',
        TreeLayout::DESCENDANTS . ChartStore::SHEETS => 'descendants-a4',
        TreeLayout::HOURGLASS => 'hourglass',
        TreeLayout::HOURGLASS . ChartStore::SHEETS => 'hourglass-a4',
        ChartStore::IMPLEXES => 'implexes',
        ChartStore::IMPLEX => 'implex',
        ChartStore::COVER_SHEET => 'cover-sheet',
    ];

    // The kinds no longer drawn, whose files are only waiting to be removed
    private const array RETIRED = ['fiche', 'livre'];

    // How long a file written aside is left before being taken for abandoned, a drawing asked by a member running meanwhile
    private const int ABANDONED_AFTER = 3600;

    // The sub-folder of a kind
    public static function of(string $kind): string
    {
        return self::FOLDERS[$kind] ?? throw new \InvalidArgumentException(\sprintf('No folder for the kind "%s".', $kind));
    }

    // Where a drawing kept right in the folder goes, "roue-I1-fr-….pdf" in "wheel/I1-fr-….pdf", null when it is none or of a kind no longer drawn: the PDF of a book, and the step of one being drawn, bore the id alone
    public static function target(string $name): ?string
    {
        $kind = self::kindOf($name);
        if (null !== $kind) {
            return isset(self::FOLDERS[$kind]) ? self::of($kind) . '/' . substr($name, \strlen($kind) + 1) : null;
        }

        return 1 === preg_match('/^.+(-[0-9a-f]{16}\.pdf|\.step)$/', $name) ? self::BOOKS . '/' . $name : null;
    }

    // The drawings kept in the sub-folders of the kinds given
    /**
     * @param list<string> $kinds
     *
     * @return list<\SplFileInfo>
     */
    public static function drawings(string $folder, array $kinds): array
    {
        $files = [];
        foreach ($kinds as $kind) {
            $files = [...$files, ...MediaFiles::entries($folder . '/' . self::of($kind))];
        }

        return array_values(array_filter($files, static fn (\SplFileInfo $file): bool => $file->isFile() && MediaFiles::isVersion($file->getFilename())));
    }

    // The drawings left right in the folder under the name of their kind, never read there any more, those of a kind no longer drawn among them
    /** @return list<\SplFileInfo> */
    public static function leftovers(string $folder): array
    {
        return array_values(array_filter(MediaFiles::entries($folder), static fn (\SplFileInfo $file): bool => $file->isFile() && null !== self::kindOf($file->getFilename())));
    }

    // The folders of the documents no longer drawn, those an application claims for its own charts left out
    /**
     * @param list<string> $claimed
     *
     * @return list<string>
     */
    public static function retired(string $folder, array $claimed): array
    {
        return array_values(array_filter(array_map(static fn (string $retired): string => $folder . '/' . $retired, array_diff(self::RETIRED_FOLDERS, $claimed)), is_dir(...)));
    }

    // The files written aside by a drawing that never ended, a process stopped before removing them, in the folder and its sub-folders: the steps ".tmp" and the PDF a preview was once drawn from, older than an hour
    /** @return list<\SplFileInfo> */
    public static function abandoned(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        $before = time() - self::ABANDONED_AFTER;

        return array_values(array_filter(iterator_to_array($files, false), static fn (\SplFileInfo $file): bool => $file->isFile() && $file->getMTime() < $before && 1 === preg_match('/(\.tmp|^preview-.+\.pdf)$/', $file->getFilename())));
    }

    // The kind a drawing was named after, the longest first: "roue-a4-I1-…" is no "roue"
    private static function kindOf(string $name): ?string
    {
        $kinds = [...array_keys(self::FOLDERS), ...self::RETIRED];
        rsort($kinds);
        $pattern = implode('|', array_map(static fn (string $kind): string => preg_quote($kind, '/'), $kinds));

        return 1 === preg_match('/^(' . $pattern . ')-.+-[0-9a-f]{16}\.(pdf|webp|jpg)$/', $name, $matches) ? $matches[1] : null;
    }
}
