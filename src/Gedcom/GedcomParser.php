<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// Parses a GEDCOM into records by id, leaving out header, submitter and trailer, which describe the file not the tree
class GedcomParser
{
    // Records that are no part of the tree
    private const array SKIPPED = ['HEAD', 'SUBM', 'SUBN', 'TRLR'];

    // The longest record id kept, the length of the xref columns
    public const int XREF_LENGTH = 20;

    // The heaviest GEDCOM read, a tree of several hundred thousand people weighing less
    public const int MAX_BYTES = 128 * 1024 ** 2;

    // The deepest line level GEDCOM allows
    private const int MAX_LEVEL = 99;

    // The records of a file, by type then id
    /** @return array<string, array<string, GedcomNode>> */
    public function parseFile(string $path): array
    {
        if (is_file($path) && filesize($path) > self::MAX_BYTES) {
            throw new InvalidGedcomException(sprintf('The GEDCOM file "%s" is too large.', basename($path)));
        }

        $content = @file_get_contents($path);
        if (false === $content) {
            throw new InvalidGedcomException(sprintf('The GEDCOM file "%s" cannot be read.', basename($path)));
        }

        return $this->parse($content);
    }

    // The records of a GEDCOM text, by type then id, a text with no header being no GEDCOM at all
    /** @return array<string, array<string, GedcomNode>> */
    public function parse(string $content): array
    {
        $records = [];
        $stack = [];
        $header = false;

        foreach (preg_split('/\r\n|\r|\n/', self::toUtf8($content)) ?: [] as $line) {
            if (1 !== preg_match('/^\s*(\d+)\s+(?:(@[^@]+@)\s+)?(\S+)(?: (.*))?$/u', $line, $matches)) {
                continue;
            }

            $level = (int) $matches[1];
            if ($level > self::MAX_LEVEL) {
                throw new InvalidGedcomException('This GEDCOM nests its lines deeper than allowed.');
            }

            $node = new GedcomNode($matches[3], $this->unescape($matches[4] ?? ''), '' !== $matches[2] ? trim($matches[2], '@') : null);
            self::refuseAnsel($level, $stack, $node);
            if (0 === $level) {
                $stack = [$node];
                $header = $header || 'HEAD' === $node->tag;
                if (null !== $node->xref && \strlen($node->xref) <= self::XREF_LENGTH && !\in_array($node->tag, self::SKIPPED, true)) {
                    $records[$node->tag][$node->xref] = $node;
                }

                continue;
            }

            $parent = $stack[$level - 1] ?? null;
            if (null === $parent) {
                continue;
            }

            if ($this->fold($parent, $node)) {
                continue;
            }

            $parent->children[] = $node;
            $stack = \array_slice($stack, 0, $level);
            $stack[$level] = $node;
        }

        if (!$header) {
            throw new InvalidGedcomException('This file has no GEDCOM header.');
        }

        return self::withInlineMedia($records);
    }

    // The records with the media written inside them added to those having a record of their own
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return array<string, array<string, GedcomNode>>
     */
    private static function withInlineMedia(array $records): array
    {
        $media = [];
        foreach ($records as $byId) {
            foreach ($byId as $record) {
                self::liftMedia($record, $media);
            }
        }

        return [] !== $media ? [...$records, 'OBJE' => ($records['OBJE'] ?? []) + $media] : $records;
    }

    // Turns inline OBJE media into records pointed to by lines, one per file, so readers find them like others
    /** @param array<string, GedcomNode> $media */
    private static function liftMedia(GedcomNode $node, array &$media): void
    {
        $children = [];
        foreach ($node->children as $child) {
            self::liftMedia($child, $media);
            $files = 'OBJE' === $child->tag && null === $child->pointer() ? array_filter($child->all('FILE'), static fn (GedcomNode $file): bool => '' !== trim($file->value)) : [];
            foreach ($files as $file) {
                $id = self::mediaId($file->value);
                if (!isset($media[$id])) {
                    $media[$id] = new GedcomNode('OBJE', '', $id);
                    $media[$id]->children = [$file, ...array_values(array_filter($child->children, static fn (GedcomNode $line): bool => 'FILE' !== $line->tag))];
                }
                $children[] = new GedcomNode('OBJE', '@' . $id . '@');
            }
            if ([] === $files) {
                $children[] = $child;
            }
        }
        $node->children = $children;
    }

    // The id of a media written without one, drawn from its path alone: the same at the next export, wherever the media stands and however the software numbers its records again
    private static function mediaId(string $path): string
    {
        return 'F_' . substr(hash('sha256', trim($path)), 0, 16);
    }

    // A CONC continues its parent's value on the same line, a CONT on a new one: folded rather than kept as children
    private function fold(GedcomNode $parent, GedcomNode $node): bool
    {
        if ('CONC' === $node->tag) {
            $parent->value .= $node->value;

            return true;
        }

        if ('CONT' === $node->tag) {
            $parent->value .= "\n" . $node->value;

            return true;
        }

        return false;
    }

    // An ANSEL header, the default character set of GEDCOM 5.5, refused: its accents are bytes of their own that would come out garbled in every name, place and note
    /** @param array<int, GedcomNode> $stack */
    private static function refuseAnsel(int $level, array $stack, GedcomNode $node): void
    {
        if (1 === $level && 'CHAR' === $node->tag && 'HEAD' === ($stack[0]->tag ?? null) && 'ANSEL' === strtoupper(trim($node->value))) {
            throw new AnselGedcomException('This GEDCOM is written in ANSEL: export it again in UTF-8.');
        }
    }

    // The text in UTF-8 without its byte order mark: a UTF-16 file converted, an ANSI one (Windows-1252, which Latin-1 is part of) too, rather than every line holding an accent being skipped
    public static function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            $content = (string) mb_convert_encoding(substr($content, 2), 'UTF-8', str_starts_with($content, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        }

        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);

        return mb_check_encoding($content, 'UTF-8') ? $content : (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    // A literal "@" is written "@@" inside a value
    private function unescape(string $value): string
    {
        return str_replace('@@', '@', $value);
    }
}
