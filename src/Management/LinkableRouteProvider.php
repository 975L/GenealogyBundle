<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Management;

use c975L\ConfigBundle\Management\LinkableRouteProviderInterface;

// The members' pages a menu link or a card of a page can point at: their own family, the surnames, the places and the search
class LinkableRouteProvider implements LinkableRouteProviderInterface
{
    public function getLinkableRoutes(): array
    {
        $routes = [];
        foreach (['genealogy_my_family', 'genealogy_surnames', 'genealogy_places', 'genealogy_search'] as $route) {
            $routes[$route] = [
                'label' => 'label.' . $route,
                'translation_domain' => 'genealogy',
            ];
        }

        return $routes;
    }
}
