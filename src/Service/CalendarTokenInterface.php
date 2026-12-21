<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

// The token of the calendar address of the tree: a site holding several trees aliases this interface to a service of its own, giving the token of the tree being read
interface CalendarTokenInterface
{
    // The token of the tree being read, empty when its calendar is not published
    public function get(): string;
}
