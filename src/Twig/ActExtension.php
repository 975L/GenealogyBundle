<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Twig\Attribute\AsTwigFunction;

// The records attesting the dates the interactive tree shows, read from its template: the address of the scan of a birth, death, marriage or divorce, and the year of a union's marriage or divorce
class ActExtension
{
    public function __construct(
        private readonly EventActs $eventActs,
    ) {
    }

    // The address of the scan attesting a date of a person or a family, null when none does
    #[AsTwigFunction('genealogy_act')]
    public function act(Person | Family $record, string $date): ?string
    {
        return $this->eventActs->url($record, $date);
    }

    // The year of a date of a person or a family, null when none is known
    #[AsTwigFunction('genealogy_act_year')]
    public function year(Person | Family $record, string $date): ?int
    {
        return EventActs::year($record, $date);
    }
}
