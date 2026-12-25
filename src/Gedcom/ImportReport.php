<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// What an import did: the records the file holds, those of the previous import it removed, and the paths of the media whose file is not in the media folder
final readonly class ImportReport
{
    /**
     * @param array<string, int> $counts
     * @param list<string>       $missing
     */
    public function __construct(
        public array $counts,
        public int $removed,
        public bool $unchanged,
        public array $missing = [],
    ) {
    }

    // The same report with the media left without a file, known once the media are written
    /** @param list<string> $missing */
    public function withMissing(array $missing): self
    {
        return new self($this->counts, $this->removed, $this->unchanged, $missing);
    }
}
