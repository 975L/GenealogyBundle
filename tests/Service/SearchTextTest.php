<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\SearchText;
use PHPUnit\Framework\TestCase;

// Every search reads its query the same way: all its words, in any order, whatever their accents or case
class SearchTextTest extends TestCase
{
    public function testTheWordsOfAQuery(): void
    {
        $this->assertSame(['helene', 'leon'], SearchText::terms('  Hélène, LÉON '));
        $this->assertSame([], SearchText::terms(' - '));
    }

    public function testATextHoldingEveryWord(): void
    {
        $this->assertTrue(SearchText::matches('SurnameItem-GivenÉlise-1922.pdf', SearchText::terms('elise surname')));
        $this->assertFalse(SearchText::matches('SurnameItem-GivenÉlise-1922.pdf', SearchText::terms('elise other')));
        $this->assertFalse(SearchText::matches('anything', []));
    }
}
