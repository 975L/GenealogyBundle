<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

// An app-added person page on the sheet or member block, with agent key, address, label and optional button picture
final readonly class PersonLink
{
    public function __construct(
        public string $key,
        public string $url,
        public string $label,
        public string $domain = 'messages',
        public ?string $preview = null,
    ) {
    }
}
