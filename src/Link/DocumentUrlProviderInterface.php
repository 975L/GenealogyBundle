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

// QR code address of a document for an app opening it, sheet page by default until an app aliases this interface
interface DocumentUrlProviderInterface
{
    // The address of a document of a person, by its kind (ChartStore::KINDS)
    public function of(string $kind, Person $person): string;

    // The address of the chart of a union of relatives, drawn from the spouse given
    public function union(Family $family, Person $person): string;
}
