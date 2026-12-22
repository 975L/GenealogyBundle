<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Link;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonUrlProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\TestCase;

// The address of a sheet the bundle gives by default
final class PersonUrlProviderTest extends TestCase
{
    // The absolute address of genealogy_person, the person named by their uid
    public function testTheSheetOfTheBundle(): void
    {
        $person = new Person('I1');

        $this->assertSame('https://example.test/genealogy_person/' . $person->getUid(), new PersonUrlProvider(TestTwig::urlGenerator())->url($person));
    }
}
