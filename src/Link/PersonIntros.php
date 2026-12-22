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

// The introductions every application provider puts at the head of a person's sheet, in the order of their providers
class PersonIntros
{
    /** @param iterable<PersonIntroProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(PersonIntroProviderInterface::TAG)]
        private readonly iterable $providers = [],
    ) {
    }

    // The introductions of this person, the empty ones left out
    /** @return list<string> */
    #[AsTwigFunction('genealogy_person_intros')]
    public function of(Person $person): array
    {
        $intros = [];
        foreach ($this->providers as $provider) {
            $intro = $provider->intro($person);
            if (null !== $intro && '' !== trim($intro)) {
                $intros[] = $intro;
            }
        }

        return $intros;
    }
}
