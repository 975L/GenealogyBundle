<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Chart\PersonChartProviderInterface;
use Symfony\Component\Filesystem\Filesystem;

// A chart of the application kept in a folder of its own, drawn for anyone, counting its purges
class TestChartProvider implements PersonChartProviderInterface
{
    public int $purges = 0;

    public function __construct(
        private readonly string $folder,
    ) {
    }

    // One chart, listed on the sheet
    public function charts(): array
    {
        return [new PersonChart('item-1', 'item', 'item_1', 'item_route', 'label.item_1'), new PersonChart('item-2', 'item-2', 'item_2', 'item_route', 'label.item_2', listed: false)];
    }

    // The PDF of the person, drawn when asked to
    public function path(string $kind, string $uid, bool $draw): ?string
    {
        $path = $this->folder . '/item/' . $uid . '.pdf';
        if ($draw && !is_file($path)) {
            new Filesystem()->dumpFile($path, '%PDF-item-1');
        }

        return $path;
    }

    // The preview drawn from the PDF
    public function preview(string $kind, string $uid): ?array
    {
        return ['fingerprint' => 'item-1', 'pdf' => fn (): string => (string) $this->path($kind, $uid, true)];
    }

    // Counts the purges
    public function purge(): void
    {
        ++$this->purges;
    }
}
