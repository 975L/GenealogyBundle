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

// Dispatched after an import changed the tree and pages were dropped, with report and prior history entry id
final readonly class TreeImportedEvent
{
    public function __construct(
        public ImportReport $report,
        public int $mark,
    ) {
    }
}
