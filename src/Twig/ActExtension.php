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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

// The records attesting the dates the interactive tree and the union dates component show, read from their templates: the address of the scan of a birth, death, marriage or divorce, and the dates of a union's marriage and divorce
class ActExtension
{
    public function __construct(
        private readonly EventActs $eventActs,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // The address of the scan attesting a date of a person or a family, null when none does
    #[AsTwigFunction('genealogy_act')]
    public function act(Person | Family $record, string $date): ?string
    {
        return $this->eventActs->url($record, $date);
    }

    // The dates of a union, its marriage then its divorce, each as far as it is known, empty when neither is known
    #[AsTwigFunction('genealogy_union_dates')]
    public function unionDates(Family $family): string
    {
        return EventActs::unionDates($family, EventActs::translator($this->translator));
    }
}
