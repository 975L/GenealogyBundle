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
use c975L\GenealogyBundle\Link\PersonLink;
use c975L\GenealogyBundle\Link\PersonLinkProviderInterface;
use c975L\GenealogyBundle\Link\PersonLinks;
use c975L\GenealogyBundle\Tests\Fixtures\TestLinkProvider;
use PHPUnit\Framework\TestCase;

// The pages the application adds to a person, gathered from every provider
final class PersonLinksTest extends TestCase
{
    // Every provider's links, in the order of the providers, for the place asked
    public function testTheLinksOfEveryProvider(): void
    {
        $person = new Person('I1');
        $links = new PersonLinks([new TestLinkProvider(), new TestLinkProvider()])->of(PersonLinkProviderInterface::ME, $person);

        $this->assertSame(['item_me', 'item_me'], array_map(static fn (PersonLink $link): string => $link->key, $links));
        $this->assertSame('/item-me/' . $person->getUid(), $links[0]->url);
    }

    // No provider, no link
    public function testNoProvider(): void
    {
        $this->assertSame([], new PersonLinks()->of(PersonLinkProviderInterface::ONLINE, new Person('I1')));
    }
}
