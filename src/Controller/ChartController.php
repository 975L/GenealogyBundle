<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Entity\Person;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The ancestor wheel of a person as a PDF to print, either as one poster or as A4 sheets to put together, the previews of the documents drawn for a person, and how well these ancestors are proven
#[IsGranted('ROLE_USER')]
class ChartController extends AbstractController
{
    // A transparent picture of one pixel, standing for a preview not drawn yet
    private const string EMPTY_GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
        private readonly PreviewStore $previewStore,
        private readonly PrivateFileResponseFactoryInterface $privateFileResponseFactory,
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
        return $this->pdf($this->wheelPdf->poster($this->person($xref)), 'roue-' . $xref . '.pdf');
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
        return $this->pdf($this->wheelPdf->sheets($this->person($xref)), 'roue-' . $xref . '-a4.pdf');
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

    // PREVIEW - the first page of the wheel, of its A4 plan or of the book, shown on the button leading to it; a book not drawn yet gives an empty picture, never kept, rather than a broken one
    #[Route(
        '/apercu/{kind}/{xref}',
        name: 'genealogy_chart_preview',
        requirements: ['kind' => 'roue|roue-a4|livre|fiche', 'xref' => Person::XREF_REQUIREMENT],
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

    // The person asked for, every person and family loaded in one query beforehand so that climbing the ancestors asks the database nothing more
    private function person(string $xref): Person
    {
        $people = $this->entityManager->createQueryBuilder()
            ->select('p', 'f')
            ->from(Person::class, 'p')
            ->leftJoin('p.parentFamily', 'f')
            ->getQuery()
            ->getResult();
        foreach ($people as $person) {
            if ($person instanceof Person && $xref === $person->getXref()) {
                return $person;
            }
        }

        throw $this->createNotFoundException();
    }

    // A PDF opened in the browser under its file name
    private function pdf(string $content, string $fileName): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $fileName),
        ]);
    }
}
