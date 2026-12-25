<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig\Components;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

// The documents search field showing the documents found under it as the member types, in one folder and those under it or in all of them; the form still leads to the page given without JavaScript
#[AsLiveComponent(name: 'c975LGenealogy:DocumentSearch', template: '@c975LGenealogy/components/DocumentSearch.html.twig')]
class DocumentSearchComponent
{
    use DefaultActionTrait;

    // Documents drawn at most: a single letter matches most of a folder, whose thumbnails would otherwise all be asked for at once
    public const int LIMIT = 60;

    #[LiveProp(writable: true)]
    public string $query = '';

    // The page the form is sent to without JavaScript
    #[LiveProp]
    public string $action = '';

    // The folder searched with those under it, all of them when null
    #[LiveProp]
    public ?string $folder = null;

    public function __construct(
        private readonly DocumentLibrary $documentLibrary,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    // The documents found, each with its folder; none for a visitor not signed in, the component answering on its own address beside the pages that carry it
    /** @return list<array{folder: string, file: \SplFileInfo}> */
    public function getFound(): array
    {
        return $this->authorizationChecker->isGranted('ROLE_USER') ? $this->documentLibrary->search($this->query, $this->folder) : [];
    }
}
