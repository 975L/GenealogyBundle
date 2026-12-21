<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

// A page the application adds for a person to their sheet or to the member's own block: the key the agents read it by, its address, its label and the picture shown on its button, none showing the button alone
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
