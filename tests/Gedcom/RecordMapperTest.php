<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Gedcom\RecordMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// A media path kept from the media folder on, a relative one whole, an absolute one without that folder as its file name, ".." never
class RecordMapperTest extends TestCase
{
    #[DataProvider('paths')]
    public function testTheMediaPathKept(string $path, string $kept): void
    {
        $this->assertSame($kept, RecordMapper::mediaPath($path, 'Medias'));
    }

    /** @return list<array{string, string}> */
    public static function paths(): array
    {
        return [
            ['/home/someone/tree/Medias/Photos/item-1.jpg', 'Photos/item-1.jpg'],
            ['C:\\Users\\someone\\Medias\\Photos\\item-1.jpg', 'Photos/item-1.jpg'],
            ['Photos/item-1.jpg', 'Photos/item-1.jpg'],
            ['/elsewhere/item-1.jpg', 'item-1.jpg'],
            ['C:/elsewhere/item-1.jpg', 'item-1.jpg'],
            ['../../Photos/./item-1.jpg', 'Photos/item-1.jpg'],
        ];
    }
}
