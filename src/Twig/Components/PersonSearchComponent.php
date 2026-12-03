<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig\Components;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\PersonSearch;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

// The people search field proposing the people as the member types, from three characters on, each leading to their sheet, to their kinship with a person or, for a member saying who they are, tying their account to them; the form still works without JavaScript
#[AsLiveComponent(name: 'c975LGenealogy:PersonSearch', template: '@c975LGenealogy/components/PersonSearch.html.twig')]
class PersonSearchComponent
{
    use DefaultActionTrait;

    // Characters typed before anybody is proposed
    public const int MIN_LENGTH = 3;

    // People proposed at most, the search page listing the others
    public const int LIMIT = 10;

    #[LiveProp(writable: true)]
    public string $query = '';

    // The placeholder of the field, as the block sets it
    #[LiveProp]
    public string $placeholder = '';

    // Whether the people found are offered to tie the member's account to, on « My sheet », rather than to open
    #[LiveProp]
    public bool $claim = false;

    // The id of the person whose kinship with the one found is shown, the people found leading to it rather than to their sheet
    #[LiveProp]
    public string $kinshipOf = '';

    // The id of the field, its own on each component so that two searches on a page keep their labels apart; kept from one render to the next
    #[LiveProp]
    public string $fieldId = '';

    public function __construct(
        private readonly PersonSearch $personSearch,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    // The id of the field drawn once, when the component is first placed on the page
    public function mount(): void
    {
        $this->fieldId = 'genealogy-person-search-' . bin2hex(random_bytes(4));
    }

    // The people proposed, null under three characters; nobody for a visitor not signed in, the component answering on its own address beside the pages that carry it
    /** @return list<Person>|null */
    public function getPeople(): ?array
    {
        if (mb_strlen(trim($this->query)) < self::MIN_LENGTH) {
            return null;
        }

        return $this->authorizationChecker->isGranted('ROLE_USER') ? $this->personSearch->search($this->query, self::LIMIT) : [];
    }
}
