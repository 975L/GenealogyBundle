<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\UiBundle\Contract\BundleStylesheetProviderInterface;

// The bundle's own stylesheet, joined to the one the bundles share: the agenda's calendar grid
class StylesheetProvider implements BundleStylesheetProviderInterface
{
    public function getStylesheets(): array
    {
        return [
            'bundles/c975lgenealogy/css/styles.min.css',
        ];
    }
}
