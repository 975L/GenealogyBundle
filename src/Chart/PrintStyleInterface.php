<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The colours an application prints the wheel, the trees and the charts of the unions in: none in the bundle, which keeps its own until an application aliases this interface to a service of its own
interface PrintStyleInterface
{
    // What tells this style from another, the PDFs drawn in the former one being drawn again when it changes; empty for the colours of the bundle
    public function name(): string;

    // The colour printed for one of the bundle, as red, green and blue between 0 and 1
    /**
     * @param list<float> $rgb
     *
     * @return list<float>
     */
    public function color(array $rgb): array;
}
