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

// The pages an application adds for a person, after the bundle's own: on their sheet among what is seen on the site (ONLINE), and on the block of the member's own sheet (ME), which the agents read too
#[AutoconfigureTag(self::TAG)]
interface PersonLinkProviderInterface
{
    public const string TAG = 'c975l.genealogy.person_link';

    // The group of the sheet listing what is seen on the site rather than downloaded
    public const string ONLINE = 'online';

    // The buttons of the block of the member's own sheet
    public const string ME = 'me';

    // The pages added at this place for this person, none to add nothing
    /** @return list<PersonLink> */
    public function links(string $place, Person $person): array;
}
