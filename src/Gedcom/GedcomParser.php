<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// Reads a GEDCOM file into its records keyed by their id ("I0001"), the header, the submitter and the trailer left out: they describe the file and whoever wrote it (an address, a phone number), never the tree
class GedcomParser
{
    // Records that are no part of the tree
    private const array SKIPPED = ['HEAD', 'SUBM', 'SUBN', 'TRLR'];

    // The longest record id kept, the length of the xref columns
    public const int XREF_LENGTH = 20;

    // The records of a file, by type then id
    /** @return array<string, array<string, GedcomNode>> */
    public function parseFile(string $path): array
    {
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

        return $records;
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
