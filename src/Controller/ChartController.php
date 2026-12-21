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
        '/roue/{uid}',
        name: 'genealogy_chart_wheel',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function wheel(string $uid): Response
    {
        return $this->stored(ChartStore::WHEEL, $uid);
    }

    // SHEETS - an assembly plan, then the A4 sheets that overlap
    #[Route(
        '/roue/{uid}/a4',
        name: 'genealogy_chart_wheel_sheets',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function wheelSheets(string $uid): Response
    {
        return $this->stored(ChartStore::WHEEL_SHEETS, $uid);
    }

    // TREE - all the ancestors, all the descendants or both of a person, drawn sideways on one page
    #[Route(
        '/arbre-pdf/{kind}/{uid}',
        name: 'genealogy_chart_tree',
        requirements: ['kind' => 'ascendants|descendants|sablier', 'uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function tree(string $kind, string $uid): Response
    {
        return $this->stored($kind, $uid);
    }

    // TREE SHEETS - an assembly plan, then the A4 sheets that overlap
    #[Route(
        '/arbre-pdf/{kind}/{uid}/a4',
        name: 'genealogy_chart_tree_sheets',
        requirements: ['kind' => 'ascendants|descendants|sablier', 'uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function treeSheets(string $kind, string $uid): Response
    {
        return $this->stored($kind . ChartStore::SHEETS, $uid);
    }

    // ANCESTOR IMPLEXES - how far the ancestors of a person fold onto themselves, generation after generation, and the ancestors holding several Sosa numbers, each leading to their sheet
    #[Route(
        '/ancetres/{uid}/implexes',
        name: 'genealogy_ancestor_implexes',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function ancestorImplexes(string $uid): Response
    {
        return $this->stored(ChartStore::IMPLEXES, $uid);
    }

    // COVER SHEET - who the person is, their family, the records held and those missing, to slip in front of their papers
    #[Route(
        '/personne/{uid}/page-de-garde',
        name: 'genealogy_cover_sheet',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function coverSheet(string $uid): Response
    {
        return $this->stored(ChartStore::COVER_SHEET, $uid);
    }

    // ARCHIVE - the charts of the person with their A4 sheets and their book once drawn, in one zip removed once sent
    #[Route(
        '/documents-pdf/{uid}',
        name: 'genealogy_chart_archive',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function archive(string $uid): BinaryFileResponse
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid]) ?? throw $this->createNotFoundException();
        $response = new BinaryFileResponse($this->chartArchive->build($person) ?? throw $this->createNotFoundException());
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->documentName->archive($person));
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response->deleteFileAfterSend();
    }

    // RELIABILITY - the ancestors generation after generation, each marked by how well the sources prove them, and the dates to check
    #[Route(
        '/fiabilite/{uid}',
        name: 'genealogy_reliability',
        requirements: ['uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function reliability(string $uid): Response
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid]) ?? throw $this->createNotFoundException();

        return $this->render('@c975LGenealogy/reliability/reliability.html.twig', ['person' => $person]);
    }

    // PREVIEW - the first page of the wheel, of a tree, of their A4 plans, of the implexes or of the book, shown on the button leading to it; a book not drawn yet gives an empty picture, never kept, rather than a broken one
    #[Route(
        '/apercu/{kind}/{uid}',
        name: 'genealogy_chart_preview',
        requirements: ['kind' => '[a-z0-9-]+', 'uid' => Person::ID_REQUIREMENT],
        methods: ['GET']
    )]
    public function preview(string $kind, string $uid): Response
    {
        $preview = $this->previewStore->get($kind, $uid);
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
    private function stored(string $kind, string $uid): Response
    {
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid]) ?? throw $this->createNotFoundException();
        $chart = $this->chartStore->get($kind, $uid) ?? throw $this->createNotFoundException();

        return $this->privateFileResponseFactory->createInlineResponse($chart, $this->documentName->of($kind, $person)) ?? throw $this->createNotFoundException();
    }
}
