<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// An application PDF per person: kind, folder, agent key, route, label, sheet listing, zip inclusion and picture
final readonly class PersonChart
{
    public function __construct(
        public string $kind,
        public string $folder,
        public string $key,
        public string $route,
        public string $label,
        public string $domain = 'messages',
        public bool $listed = true,
        public ?string $image = null,
    ) {
    }
}
