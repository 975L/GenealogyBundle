<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\FamilyRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// What links a person to the others: their kinship with another person, the member by default, the unions of spouses already related by blood, and the places their ancestors came from
#[IsGranted('ROLE_USER')]
class LineageController extends AbstractController
{
    public function __construct(
        private readonly PersonRepository $personRepository,
    ) {
    }

    // KINSHIP - how a person is related to another, the member themselves when tied to someone else in the tree, the other being chosen by the search otherwise
    #[Route(
        path: '/parente/{xref}',
        name: 'genealogy_kinship',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function kinship(Request $request, AccountRepository $accountRepository, string $xref): Response
    {
        $person = $this->personRepository->findOneByXref($xref) ?? throw $this->createNotFoundException('Person not found');
        $otherXref = $request->query->getString('avec');
        if ('' === $otherXref) {
            $user = $this->getUser();
            $otherXref = $user instanceof UserInterface && null !== $user->getId() ? (string) $accountRepository->findXrefOf((int) $user->getId()) : '';
        }
        $other = '' === $otherXref || $otherXref === $xref ? null : $this->personRepository->findOneByXref($otherXref);

        return $this->render('@c975LGenealogy/lineage/kinship.html.twig', [
            'person' => $person,
            'other' => $other,
            'query' => $request->query->getString('qui'),
        ]);
    }

    // IMPLEXES - the unions of spouses already related by blood, the closest ties first, each with its common ancestors, the two lines down to the spouses and its drawing
    #[Route(
        path: '/implexes',
        name: 'genealogy_implexes',
        methods: ['GET']
    )]
    public function implexes(): Response
    {
        return $this->render('@c975LGenealogy/lineage/implexes.html.twig');
    }

    // IMPLEX PDF - the drawing of a union of spouses related by blood, drawn the first time it is asked for after an import
    #[Route(
        path: '/implexes/{xref}.pdf',
        name: 'genealogy_implex_pdf',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function implexPdf(ChartStore $chartStore, FamilyRepository $familyRepository, PrivateFileResponseFactoryInterface $privateFileResponseFactory, DocumentName $documentName, string $xref): Response
    {
        $family = $familyRepository->findOneBy(['xref' => $xref]) ?? throw $this->createNotFoundException('Union not found');
        $chart = $chartStore->implex($xref) ?? throw $this->createNotFoundException('Union not found');

        return $privateFileResponseFactory->createInlineResponse($chart, $documentName->union($family)) ?? throw $this->createNotFoundException();
    }

    // ANCESTOR MAP - the birthplaces of the ancestors of a person on a map, then generation after generation
    #[Route(
        path: '/carte/{xref}',
        name: 'genealogy_ancestor_map',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function ancestorMap(string $xref): Response
    {
        return $this->render('@c975LGenealogy/lineage/ancestor_map.html.twig', [
            'person' => $this->personRepository->findOneByXref($xref) ?? throw $this->createNotFoundException('Person not found'),
        ]);
    }

    // ANCESTOR PIN - the marker of a generation on the ancestor map, in its colour and bearing its number, the same for every person and kept a week
    #[Route(
        path: '/carte/repere/{generation}.svg',
        name: 'genealogy_ancestor_pin',
        requirements: ['generation' => '[1-9]\\d?'],
        methods: ['GET']
    )]
    public function ancestorPin(int $generation): Response
    {
        return $this->picture($this->renderView('@c975LGenealogy/lineage/pin.svg.twig', ['generation' => $generation, 'color' => AncestorPlaces::color($generation)]), 604800);
    }

    // ANCESTOR MAP PREVIEW - the birthplaces of the ancestors drawn small for the button of the sheet leading to the map, kept until the next import
    #[Route(
        path: '/carte/{xref}/apercu.svg',
        name: 'genealogy_ancestor_map_preview',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function ancestorMapPreview(AncestorPlaces $ancestorPlaces, TagAwareCacheInterface $cache, string $xref): Response
    {
        $svg = $cache->get('c975l_genealogy_map_preview_' . hash('xxh128', $xref), function (ItemInterface $item) use ($ancestorPlaces, $xref): string {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);
            $ancestry = $ancestorPlaces->of($xref) ?? throw $this->createNotFoundException('Person not found');

            return $this->renderView('@c975LGenealogy/lineage/map_preview.svg.twig', ['sketch' => AncestorPlaces::sketch($ancestry, 400)]);
        });

        return $this->picture($svg, 3600);
    }

    // An SVG picture kept by the member's browser, the session's own no-cache header left out
    private function picture(string $svg, int $maxAge): Response
    {
        $response = new Response($svg, Response::HTTP_OK, ['Content-Type' => 'image/svg+xml']);
        $response->setPrivate();
        $response->setMaxAge($maxAge);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }
}
