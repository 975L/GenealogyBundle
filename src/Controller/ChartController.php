<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The ancestor wheel of a person as a PDF to print, either as one poster or as A4 sheets to put together
#[IsGranted('ROLE_USER')]
class ChartController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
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
