<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The drawing of a union of relatives and the records proving it, in the reader's language, every address absolute so that the PDF reads them away from the site as the page does
class ImplexDrawing
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly EventActs $eventActs,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // The boxes, lines and texts of the union, laid out
    /** @param array{person: Person, other: Person, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship */
    public function layout(Family $family, array $kinship): ImplexLayout
    {
        return ImplexLayout::of($family, $kinship, EventActs::translator($this->translator), $this->act(...), fn (Person $person): string => $this->urlGenerator->generate('genealogy_person', ['xref' => $person->getXref()], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    // The records proving each link of the union
    /**
     * @param array{person: Person, other: Person, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship
     *
     * @return list<array{text: string, date: ?string, url: ?string}>
     */
    public function proofs(Family $family, array $kinship): array
    {
        return ImplexProofs::of($family, $kinship, EventActs::translator($this->translator), $this->act(...));
    }

    // The address of the record attesting a date
    private function act(Person | Family $record, string $date): ?string
    {
        return $this->eventActs->url($record, $date, true);
    }
}
