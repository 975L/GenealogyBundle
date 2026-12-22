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
use c975L\GenealogyBundle\Link\PersonIntroProviderInterface;
use c975L\GenealogyBundle\Link\PersonIntros;
use PHPUnit\Framework\TestCase;

// The introductions the application puts at the head of a sheet, gathered from every provider
final class PersonIntrosTest extends TestCase
{
    // Every provider's introduction in their order, an empty one left out
    public function testTheIntroductionsOfEveryProvider(): void
    {
        $first = $this->createStub(PersonIntroProviderInterface::class);
        $first->method('intro')->willReturnCallback(static fn (Person $person): string => '<p>item-' . $person->getXref() . '</p>');
        $empty = $this->createStub(PersonIntroProviderInterface::class);
        $empty->method('intro')->willReturn(' ');
        $none = $this->createStub(PersonIntroProviderInterface::class);
        $none->method('intro')->willReturn(null);

        $this->assertSame(['<p>item-I1</p>'], new PersonIntros([$first, $empty, $none])->of(new Person('I1')));
    }

    // No provider, no introduction
    public function testNoProvider(): void
    {
        $this->assertSame([], new PersonIntros()->of(new Person('I1')));
    }
}
