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
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

// The pages every application provider adds for a person at a place, in the order of their providers, for the templates and the agents
class PersonLinks
{
    /** @param iterable<PersonLinkProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(PersonLinkProviderInterface::TAG)]
        private readonly iterable $providers = [],
    ) {
    }

    // The pages added at this place for this person
    /** @return list<PersonLink> */
    #[AsTwigFunction('genealogy_person_links')]
    public function of(string $place, Person $person): array
    {
        $links = [];
        foreach ($this->providers as $provider) {
            $links = [...$links, ...$provider->links($place, $person)];
        }

        return $links;
    }
}
