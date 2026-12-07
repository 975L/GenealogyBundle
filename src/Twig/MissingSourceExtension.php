<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\MissingSources;
use Twig\Attribute\AsTwigFunction;

// The records the member's own ancestors still miss, for the block asking for them and the sheets of the people it lists
class MissingSourceExtension
{
    public function __construct(
        private readonly MissingSources $missingSources,
        private readonly MemberExtension $memberExtension,
    ) {
    }

    // The nearest generation of the member's ancestors still missing records, null for a member not tied to the tree or with nothing missing
    /** @return array<string, mixed>|null */
    #[AsTwigFunction('genealogy_missing_sources')]
    public function generation(): ?array
    {
        $me = $this->memberExtension->me();

        return null !== $me ? $this->missingSources->nextGeneration($me->getXref()) : null;
    }

    // The records of a person among those the member's nearest generation misses, none for anybody else
    /** @return list<array<string, mixed>> */
    #[AsTwigFunction('genealogy_missing_sources_of')]
    public function of(Person $person): array
    {
        $me = $this->memberExtension->me();

        return null !== $me ? $this->missingSources->ofPerson($me->getXref(), $person->getXref()) : [];
    }
}
