<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Management;

use c975L\GenealogyBundle\Management\LinkableRouteProvider;
use PHPUnit\Framework\TestCase;

// The members' pages offered to menus and cards, each named by its own label
class LinkableRouteProviderTest extends TestCase
{
    public function testTheMembersPagesAreOffered(): void
    {
        $routes = new LinkableRouteProvider()->getLinkableRoutes();

        $this->assertSame(['genealogy_my_sheet', 'genealogy_explore', 'genealogy_surnames', 'genealogy_places', 'genealogy_search', 'genealogy_agenda', 'genealogy_documents', 'genealogy_missing_sources', 'genealogy_implexes'], array_keys($routes));
        $this->assertSame(['label' => 'label.genealogy_places', 'translation_domain' => 'genealogy'], $routes['genealogy_places']);
    }
}
