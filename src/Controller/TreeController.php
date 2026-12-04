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
use c975L\GenealogyBundle\Chart\HourglassLayout;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\EventActs;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// The tree of the family around a person, drawn on the server as an SVG: ancestors above, spouses beside, descendants below, each box opening the tree around its person, and its preview
#[IsGranted('ROLE_USER')]
class TreeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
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

    // The person asked for and the hourglass around them, a 404 for someone unknown
    /** @return array{person: Person, chart: array<string, mixed>} */
    private function chart(string $xref): array
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $person = $tree->get($xref) ?? throw $this->createNotFoundException();

        return ['person' => $person, 'chart' => HourglassLayout::of($person, $tree, EventActs::translator($this->translator))];
    }
}
