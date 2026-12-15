<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\AncestorTree;
use c975L\GenealogyBundle\Chart\HourglassLayout;
use c975L\GenealogyBundle\Chart\WheelLayout;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\TreeGraph;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// The tree of the family around a person, drawn on the server as an SVG: ancestors above, spouses beside, descendants below, each box opening the tree around its person, and its preview; their ancestor wheel drawn the same way; the whole tree in 3D around a person, drawn in the browser
#[IsGranted('ROLE_USER')]
class TreeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly EventActs $eventActs,
    ) {
    }

    // TREE - the hourglass around the person asked for
    #[Route(
        path: '/arbre/{xref}',
        name: 'genealogy_tree',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function tree(string $xref): Response
    {
        return $this->render('@c975LGenealogy/tree/tree.html.twig', $this->chart($xref));
    }

    // PREVIEW - the same tree drawn small, its boxes without names, shown on the button leading to it; coloured by attributes rather than by the page's stylesheet, which a picture does not read
    #[Route(
        path: '/arbre/{xref}/apercu.svg',
        name: 'genealogy_tree_preview',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function preview(string $xref): Response
    {
        $response = $this->render('@c975LGenealogy/tree/preview.svg.twig', $this->chart($xref));
        $response->headers->set('Content-Type', 'image/svg+xml');
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    // WHEEL - the ancestor wheel of the person asked for, the one printed drawn on the page, each ancestor opening their own
    #[Route(
        path: '/roue-interactive/{xref}',
        name: 'genealogy_wheel',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function wheel(string $xref): Response
    {
        $person = FamilyTree::load($this->entityManager, true)->get($xref) ?? throw $this->createNotFoundException();
        $ancestors = AncestorTree::of($person);

        return $this->render('@c975LGenealogy/tree/wheel.html.twig', ['person' => $person, 'ancestors' => $ancestors->people, 'tree' => $ancestors, 'wheel' => WheelLayout::of($ancestors, EventActs::translator($this->translator), $this->eventActs->url(...))]);
    }

    // TREE 3D - the whole tree in 3D around the person asked for, their ancestors on a cone above them and their descendants below, drawn in the browser from the data below
    #[Route(
        path: '/arbre-3d/{xref}',
        name: 'genealogy_tree_3d',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function tree3d(string $xref): Response
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw $this->createNotFoundException();

        return $this->render('@c975LGenealogy/tree/tree_3d.html.twig', ['person' => $person]);
    }

    // TREE 3D DATA - every person and family the 3D tree lays out, answered "not modified" while the tree is the same
    #[Route(
        path: '/arbre-3d.json',
        name: 'genealogy_tree_3d_data',
        methods: ['GET']
    )]
    public function tree3dData(TreeGraph $treeGraph, Request $request): JsonResponse
    {
        $response = new JsonResponse($treeGraph->data());
        $response->setPrivate();
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->isNotModified($request);

        return $response;
    }

    // The person asked for and the hourglass around them, a 404 for someone unknown
    /** @return array{person: Person, chart: array<string, mixed>} */
    private function chart(string $xref): array
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $person = $tree->get($xref) ?? throw $this->createNotFoundException();

        return ['person' => $person, 'chart' => HourglassLayout::of($person, $tree, EventActs::translator($this->translator))];
    }
}
