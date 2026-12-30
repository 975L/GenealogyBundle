<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

// The wheels already printed on A4 sheets, whose angles and grid the next ones keep: none in the bundle, which lays each out anew until an application aliases this interface to a service of its own
interface WheelPrintProviderInterface
{
    // The last print of a person's wheel in a language, null when it was never printed
    public function find(string $uid, string $locale): ?WheelPrint;
}
