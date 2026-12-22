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
use c975L\GenealogyBundle\Link\PersonIntroProviderInterface;

// An introduction of the application at the head of a sheet, set by the test reading it
final class TestIntroProvider implements PersonIntroProviderInterface
{
    // The HTML given for every person, none by default
    public static ?string $intro = null;

    public function intro(Person $person): ?string
    {
        return self::$intro;
    }
}
