<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

use c975L\GenealogyBundle\Entity\Person;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// What an application puts at the head of a person's sheet, out of its cache since it may depend on the visitor: HTML the application rendered, sanitized as rich text (c975l.rich) when shown
#[AutoconfigureTag(self::TAG)]
interface PersonIntroProviderInterface
{
    public const string TAG = 'c975l.genealogy.person_intro';

    // The HTML put at the head of the sheet of this person, null to add nothing
    public function intro(Person $person): ?string;
}
