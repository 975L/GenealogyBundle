<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use PHPUnit\Framework\TestCase;

// The previews of the charts of the application beside the bundle's
final class PreviewStoreTest extends TestCase
{
    // The charts the application lists on the sheet are previewed after the bundle's, an unlisted one never
    public function testTheKindsOfTheApplication(): void
    {
        $listed = new PersonChart('item-1', 'item', 'item_1', 'item_route', 'label.item_1');
        $unlisted = new PersonChart('item-2', 'item-2', 'item_2', 'item_route', 'label.item_2', listed: false);
        $chartStore = $this->createStub(ChartStore::class);
        $chartStore->method('added')->willReturn([$listed, $unlisted]);
        $chartStore->method('chart')->willReturnCallback(static fn (string $kind): ?PersonChart => ['item-1' => $listed, 'item-2' => $unlisted][$kind] ?? null);
        $store = new PreviewStore($chartStore, new TestFolders(['thumbnails' => sys_get_temp_dir()]));

        $this->assertSame([...PreviewStore::KINDS, 'item-1'], $store->kinds());
        $this->assertNull($store->get('item-2', 'item-1'));
    }
}
