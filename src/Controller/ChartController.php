<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Chart\ChartArchive;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Entity\Person;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The ancestor wheel and the trees of a person as PDF to print, either as one poster or as A4 sheets to put together, the implexes of their ancestors, all of them at once in a zip, the previews of the documents drawn for a person, and how well these ancestors are proven
#[IsGranted('ROLE_USER')]
class ChartController extends AbstractController
{
    // A transparent picture of one pixel, standing for a preview not drawn yet
    private const string EMPTY_GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChartStore $chartStore,
        private readonly PreviewStore $previewStore,
        private readonly PrivateFileResponseFactoryInterface $privateFileResponseFactory,
        private readonly ChartArchive $chartArchive,
        private readonly DocumentName $documentName,
    ) {
    }

    // POSTER - the whole wheel on one page at its real size
    #[Route(
        '/roue/{xref}',
        name: 'genealogy_chart_wheel',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function wheel(string $xref): Response
    {
        return $this->stored(ChartStore::WHEEL, $xref);
    }

    // SHEETS - an assembly plan, then the A4 sheets that overlap
    #[Route(
        '/roue/{xref}/a4',
        name: 'genealogy_chart_wheel_sheets',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function wheelSheets(string $xref): Response
    {
        return $this->stored(ChartStore::WHEEL_SHEETS, $xref);
    }

    // TREE - all the ancestors, all the descendants or both of a person, drawn sideways on one page
    #[Route(
        '/arbre-pdf/{kind}/{xref}',
        name: 'genealogy_chart_tree',
        requirements: ['kind' => 'ascendants|descendants|sablier', 'xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function tree(string $kind, string $xref): Response
    {
        return $this->stored($kind, $xref);
    }

    // TREE SHEETS - an assembly plan, then the A4 sheets that overlap
    #[Route(
        '/arbre-pdf/{kind}/{xref}/a4',
        name: 'genealogy_chart_tree_sheets',
        requirements: ['kind' => 'ascendants|descendants|sablier', 'xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function treeSheets(string $kind, string $xref): Response
    {
        return $this->stored($kind . ChartStore::SHEETS, $xref);
    }

    // ANCESTOR IMPLEXES - how far the ancestors of a person fold onto themselves, generation after generation, and the ancestors holding several Sosa numbers, each leading to their sheet
    #[Route(
        '/ancetres/{xref}/implexes',
        name: 'genealogy_ancestor_implexes',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function ancestorImplexes(string $xref): Response
    {
        return $this->stored(ChartStore::IMPLEXES, $xref);
    }

    // COVER SHEET - who the person is, their family, the records held and those missing, to slip in front of their papers
    #[Route(
        '/personne/{xref}/page-de-garde',
        name: 'genealogy_cover_sheet',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function coverSheet(string $xref): Response
    {
        return $this->stored(ChartStore::COVER_SHEET, $xref);
    }

    // ARCHIVE - the charts of the person with their A4 sheets and their book once drawn, in one zip removed once sent
    #[Route(
        '/documents-pdf/{xref}',
        name: 'genealogy_chart_archive',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function archive(string $xref): BinaryFileResponse
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw $this->createNotFoundException();
        $response = new BinaryFileResponse($this->chartArchive->build($person) ?? throw $this->createNotFoundException());
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->documentName->archive($person));
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response->deleteFileAfterSend();
    }

    // RELIABILITY - the ancestors generation after generation, each marked by how well the sources prove them, and the dates to check
    #[Route(
        '/fiabilite/{xref}',
        name: 'genealogy_reliability',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function reliability(string $xref): Response
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw $this->createNotFoundException();

        return $this->render('@c975LGenealogy/reliability/reliability.html.twig', ['person' => $person]);
    }

    // PREVIEW - the first page of the wheel, of a tree, of their A4 plans, of the implexes or of the book, shown on the button leading to it; a book not drawn yet gives an empty picture, never kept, rather than a broken one
    #[Route(
        '/apercu/{kind}/{xref}',
        name: 'genealogy_chart_preview',
        requirements: ['kind' => 'roue|roue-a4|ascendants|ascendants-a4|descendants|descendants-a4|sablier|sablier-a4|implexes|garde|livre', 'xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function preview(string $kind, string $xref): Response
    {
        $preview = $this->previewStore->get($kind, $xref);
        if (null === $preview) {
            return new Response(self::EMPTY_GIF, Response::HTTP_OK, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store']);
        }

        $response = $this->privateFileResponseFactory->createInlineResponse($preview) ?? throw $this->createNotFoundException();
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    // A chart kept as PDF, drawn the first time it is asked for after an import, opened in the browser under its file name
    private function stored(string $kind, string $xref): Response
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw $this->createNotFoundException();
        $chart = $this->chartStore->get($kind, $xref) ?? throw $this->createNotFoundException();

        return $this->privateFileResponseFactory->createInlineResponse($chart, $this->documentName->of($kind, $person)) ?? throw $this->createNotFoundException();
    }
}
