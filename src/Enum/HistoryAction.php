<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Enum;

// What an import did to a detail of the tree
enum HistoryAction: string
{
    case Added = 'added';
    case Changed = 'changed';
    case Removed = 'removed';
}
