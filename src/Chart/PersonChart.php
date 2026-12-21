<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// A PDF the application draws for a person beside the bundle's charts: the kind naming it in the address of its preview, the sub-folder its files are kept in, the key the agents read it by, the route opening it given the uid, its label, and whether the sheet lists it with its preview among the PDF and the zip gathers it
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
    ) {
    }
}
