<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Chart\PrintStyleInterface;

// An application printing everything in one colour, under the name given
class TestPrintStyle implements PrintStyleInterface
{
    public function __construct(
        private readonly string $name,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    // The same colour whatever the one asked for
    public function color(array $rgb): array
    {
        return [0.11, 0.22, 0.33];
    }
}
