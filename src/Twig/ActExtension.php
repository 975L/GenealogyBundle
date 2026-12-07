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

// The records attesting the dates the interactive tree, the sheets and the union dates component show, read from their templates: the address of the scan of a birth, death, marriage or divorce or of a citation, the page a media opens on, and the dates of a union's marriage and divorce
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

    // The document page of the scan a citation carries, which holds its transcription, null when it carries none with such a page
    /** @param array<string, mixed> $citation */
    #[AsTwigFunction('genealogy_citation_act')]
    public function citationAct(array $citation): ?string
    {
        return $this->eventActs->documentUrl(\is_string($citation['media'] ?? null) ? $citation['media'] : null);
    }

    // The page a media of the tree opens on: its document page when it stands in a folder of the media folder, the file itself otherwise
    #[AsTwigFunction('genealogy_media_page')]
    public function mediaPage(string $path): string
    {
        return $this->eventActs->address($path);
    }

    // The dates of a union, its marriage then its divorce, each as far as it is known, empty when neither is known
    #[AsTwigFunction('genealogy_union_dates')]
    public function unionDates(Family $family): string
    {
        return EventActs::unionDates($family, EventActs::translator($this->translator));
    }
}
