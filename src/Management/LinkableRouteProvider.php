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

// The members' pages a menu link or a card of a page can point at: the member's own sheet, the page to explore the tree, the surnames, the places, the search, the agenda, the documents, the missing sources and the unions between relatives
class LinkableRouteProvider implements LinkableRouteProviderInterface
{
    public function getLinkableRoutes(): array
    {
        $routes = [];
        foreach (['genealogy_my_sheet', 'genealogy_explore', 'genealogy_surnames', 'genealogy_places', 'genealogy_search', 'genealogy_agenda', 'genealogy_documents', 'genealogy_missing_sources', 'genealogy_implexes'] as $route) {
            $routes[$route] = [
                'label' => 'label.' . $route,
                'translation_domain' => 'genealogy',
            ];
        }

        return $routes;
    }
}
