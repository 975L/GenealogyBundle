<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Service\GedcomStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// Hands the tree to the Topola viewer, which fetches the GEDCOM from outside the site with no session of its own: the file only answers a signed address valid one hour, which only a signed-in member is given
class TopolaController extends AbstractController
{
    private const string VIEWER_URL = 'https://pewu.github.io/topola-viewer/#/view?url=';

    public function __construct(
        private readonly UriSigner $uriSigner,
        private readonly GedcomStore $gedcomStore,
    ) {
    }

    // OPEN - signed afresh at each click, so that a link passed on stops working within the hour
    #[IsGranted('ROLE_USER')]
    #[Route(
        path: '/topola',
        name: 'genealogy_topola',
        methods: ['GET']
    )]
    public function open(): RedirectResponse
    {
        $gedcomUrl = $this->uriSigner->sign($this->generateUrl('genealogy_topola_gedcom', [], UrlGeneratorInterface::ABSOLUTE_URL), new \DateInterval('PT1H'));

        return $this->redirect(self::VIEWER_URL . rawurlencode($gedcomUrl));
    }

    // GEDCOM - outside the members' paths, the signature being the gate: a missing or altered one answers 404, an expired one 403
    #[IsSignatureValid]
    #[Route(
        path: '/gedcom/tree.ged',
        name: 'genealogy_topola_gedcom',
        methods: ['GET']
    )]
    public function gedcom(): BinaryFileResponse
    {
        // The copy without submitter nor contact details, never the file imported
        $path = $this->gedcomStore->getPublicPath();
        if (!is_file($path)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'tree.ged');

        // Read by the viewer from another origin, and kept by nobody along the way
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
