<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// A GEDCOM in UTF-8 without whoever wrote it nor anybody's contact details, the copy handed to the viewers outside the site: the import never reads them, so nothing that leaves the site does either
final class GedcomRedactor
{
    // Tags whose whole subtree is a submitter or someone's address, phone, e-mail or website
    private const array REMOVED = ['SUBM', 'SUBN', 'ADDR', 'PHON', 'EMAIL', 'EMAI', '_EMAIL', 'FAX', 'WWW'];

    // The text of a GEDCOM, those subtrees left out and its character set declared as the UTF-8 it is now written in
    public static function redact(string $content): string
    {
        $lines = [];
        $parents = [];
        $removedLevel = null;
        foreach (preg_split('/\r\n|\r|\n/', GedcomParser::toUtf8($content)) ?: [] as $line) {
            if (1 !== preg_match('/^\s*(\d+)\s+(?:@[^@]+@\s+)?(\S+)/', $line, $matches)) {
                continue;
            }

            $level = (int) $matches[1];
            if (null !== $removedLevel && $level > $removedLevel) {
                continue;
            }

            $parents[$level] = $matches[2];
            $removedLevel = self::removed($matches[2], $parents[$level - 1] ?? null) ? $level : null;
            if (null === $removedLevel) {
                $lines[] = self::line($line, $level, $matches[2]);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    // Whether a line and its subtree are left out: a submitter, contact details, or the TYPE of a residence, which some software fills with the address
    private static function removed(string $tag, ?string $parent): bool
    {
        return \in_array($tag, self::REMOVED, true) || ('TYPE' === $tag && 'RESI' === $parent);
    }

    // A line as the copy writes it: the character set declared as UTF-8, a residence without the address some software writes as its value
    private static function line(string $line, int $level, string $tag): string
    {
        return match (true) {
            1 === $level && 'CHAR' === $tag => '1 CHAR UTF-8',
            'RESI' === $tag => (string) preg_replace('/(\sRESI)\b.*$/', '$1', $line),
            default => $line,
        };
    }
}
