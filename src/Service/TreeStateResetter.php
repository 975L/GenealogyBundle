<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

// Forgets what every service kept of the tree, for a site reading several trees within one process (a scheduled run over each of them, a worker), which calls it each time it changes tree
class TreeStateResetter
{
    /** @param iterable<TreeStateInterface> $states */
    public function __construct(
        #[AutowireIterator(TreeStateInterface::STATE_TAG)]
        private readonly iterable $states,
    ) {
    }

    // Empties every service keeping a part of the tree
    public function reset(): void
    {
        foreach ($this->states as $state) {
            $state->reset();
        }
    }
}
