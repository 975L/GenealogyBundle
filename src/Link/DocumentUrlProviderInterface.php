<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;

// The absolute address the QR code of a document leads to, for an application opening the document itself: none in the bundle, whose codes lead to the sheet of the person (PersonUrlProviderInterface) until an application aliases this interface to a service of its own
interface DocumentUrlProviderInterface
{
    // The address of a document of a person, by its kind (ChartStore::KINDS)
    public function of(string $kind, Person $person): string;

    // The address of the chart of a union of relatives, drawn from the spouse given
    public function union(Family $family, Person $person): string;
}
