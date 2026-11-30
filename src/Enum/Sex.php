<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Enum;

// The sex the GEDCOM gives a person, its SEX value kept as is
enum Sex: string
{
    case Male = 'M';
    case Female = 'F';
    case Unknown = 'U';

    // The value of a SEX line, anything else than M or F being unknown
    public static function fromGedcom(?string $value): self
    {
        return self::tryFrom(strtoupper(trim((string) $value))) ?? self::Unknown;
    }
}
