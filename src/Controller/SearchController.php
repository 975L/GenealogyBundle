<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Service\PersonSearch;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The search of the people of the tree, by their names or id
#[IsGranted('ROLE_USER')]
class SearchController extends AbstractController
{
    public function __construct(
        private readonly PersonSearch $personSearch,
    ) {
    }

    // SEARCH - the form, then the people found, each leading to their sheet
    #[Route(
        path: '/recherche',
        name: 'genealogy_search',
        methods: ['GET']
    )]
    public function search(Request $request): Response
    {
        $query = trim($request->query->getString('q'));

        return $this->render('@c975LGenealogy/search/search.html.twig', [
            'query' => $query,
            'people' => $this->personSearch->search($query),
            'limit' => PersonSearch::LIMIT,
        ]);
    }
}
