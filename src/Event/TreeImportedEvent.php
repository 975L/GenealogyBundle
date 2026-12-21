<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Event;

use c975L\GenealogyBundle\Gedcom\ImportReport;

// Dispatched once an import changed the tree and the pages kept of it were dropped: its report, and the latest entry of the history before it ran (0 for the tree's first import), so that a listener reads what this import alone changed
final readonly class TreeImportedEvent
{
    public function __construct(
        public ImportReport $report,
        public int $mark,
    ) {
    }
}
