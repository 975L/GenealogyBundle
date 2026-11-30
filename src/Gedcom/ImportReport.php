<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// What an import did: the records the file holds, and those of the previous import it removed
final readonly class ImportReport
{
    /** @param array<string, int> $counts */
    public function __construct(
        public array $counts,
        public int $removed,
        public bool $unchanged,
    ) {
    }
}
