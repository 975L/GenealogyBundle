<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The ways into the tree other than a person: its surnames, and its places on a map
#[IsGranted('ROLE_USER')]
class DirectoryController extends AbstractController
{
    public function __construct(
        private readonly SurnameIndex $surnameIndex,
        private readonly PlaceDirectory $placeDirectory,
    ) {
    }

    // SURNAMES - every surname of the tree, by its first letter
    #[Route(
        path: '/noms',
        name: 'genealogy_surnames',
        methods: ['GET']
    )]
    public function surnames(): Response
    {
        return $this->render('@c975LGenealogy/directory/surnames.html.twig', [
            'letters' => $this->surnameIndex->letters(),
        ]);
    }

    // SURNAME - the people bearing it
    #[Route(
        path: '/noms/{surname}',
        name: 'genealogy_surname',
        requirements: ['surname' => Requirement::CATCH_ALL],
        methods: ['GET']
    )]
    public function surname(string $surname): Response
    {
        $people = $this->surnameIndex->people($surname);
        if ([] === $people) {
            throw $this->createNotFoundException();
        }

        return $this->render('@c975LGenealogy/directory/surname.html.twig', [
            'surname' => $surname,
            'people' => $people,
        ]);
    }

    // PLACES - the map of the places of the tree, then their list
    #[Route(
        path: '/lieux',
        name: 'genealogy_places',
        methods: ['GET']
    )]
    public function places(): Response
    {
        return $this->render('@c975LGenealogy/directory/places.html.twig', [
            'places' => $this->placeDirectory->all(),
        ]);
    }

    // PLACE - a place on the map, and who was born, married or died there
    #[Route(
        path: '/lieu/{id}',
        name: 'genealogy_place',
        requirements: ['id' => Requirement::DIGITS],
        methods: ['GET']
    )]
    public function place(#[MapEntity(id: 'id')] Place $place): Response
    {
        return $this->render('@c975LGenealogy/directory/place.html.twig', [
            'place' => $place,
            'events' => $this->placeDirectory->events($place),
        ]);
    }
}
