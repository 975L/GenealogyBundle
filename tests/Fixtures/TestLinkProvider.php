<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonLink;
use c975L\GenealogyBundle\Link\PersonLinkProviderInterface;

// A page of the application offered on the sheet of a person and on "My sheet"
final class TestLinkProvider implements PersonLinkProviderInterface
{
    // One link in each place, named after it
    public function links(string $place, Person $person): array
    {
        return [new PersonLink('item_' . $place, '/item-' . $place . '/' . $person->getUid(), 'label.item_' . $place)];
    }
}
