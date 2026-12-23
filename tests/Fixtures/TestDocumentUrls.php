<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\DocumentUrlProviderInterface;

// An application opening each document at an address of its own
class TestDocumentUrls implements DocumentUrlProviderInterface
{
    // The kind, then the person
    public function of(string $kind, Person $person): string
    {
        return 'https://catalog.example/document/' . $kind . '/' . $person->getXref();
    }

    // The union, then the spouse it is drawn from
    public function union(Family $family, Person $person): string
    {
        return 'https://catalog.example/union/' . $family->getXref() . '/' . $person->getXref();
    }
}
