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
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// The sheet of the bundle, the route genealogy_person
#[AsAlias(PersonUrlProviderInterface::class)]
class PersonUrlProvider implements PersonUrlProviderInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // The absolute address of genealogy_person for the uid of the person
    public function url(Person $person): string
    {
        return $this->urlGenerator->generate('genealogy_person', ['uid' => $person->getUid()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
