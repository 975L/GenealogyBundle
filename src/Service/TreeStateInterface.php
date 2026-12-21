<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Service\ResetInterface;

// A service keeping what it read of the tree: forgotten between two requests of a long-running process, and by TreeStateResetter when a site reads another tree within the same process
#[AutoconfigureTag(self::STATE_TAG)]
interface TreeStateInterface extends ResetInterface
{
    public const string STATE_TAG = 'c975l.genealogy.tree_state';
}
