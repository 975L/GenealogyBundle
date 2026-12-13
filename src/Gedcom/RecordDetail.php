<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\HistoryEntry;

// One thing a record of a GEDCOM holds, as the history compares it from a file to the next: its values as written, what tells it apart from another of its kind, and the day the software says it was created
final readonly class RecordDetail
{
    /** @param list<string> $value */
    public function __construct(
        public string $kind,
        public ?string $detail,
        public array $value,
        public string $compared,
        public ?\DateTimeImmutable $created = null,
    ) {
    }

    // What two details of successive files are paired by: the events of one tag, a media, a source, a name
    public function group(): string
    {
        return $this->kind . '|' . $this->detail;
    }

    // What an entry of the history is found again by in a later file
    /** @param list<string> $value */
    public static function key(string $xref, string $kind, ?string $detail, array $value): string
    {
        $told = \in_array($kind, [HistoryEntry::RECORD, HistoryEntry::MEDIA], true) ? '' : implode('|', $value);

        return implode('|', [$xref, $kind, $detail, $told]);
    }
}
