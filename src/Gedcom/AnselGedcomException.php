<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// A GEDCOM written in ANSEL: refused with a message of its own, since exporting it again in UTF-8 is all it takes
class AnselGedcomException extends InvalidGedcomException
{
}
