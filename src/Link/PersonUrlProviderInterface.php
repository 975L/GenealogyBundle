<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

use c975L\GenealogyBundle\Entity\Person;

// Absolute address of a person's sheet used outside the site, aliasable by sites serving the tree elsewhere
interface PersonUrlProviderInterface
{
    // The absolute address of the sheet of the person
    public function url(Person $person): string;
}
