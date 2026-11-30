<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Entity\Person;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The printable book of a person, drawn on demand and kept until the tree changes what it shows
#[IsGranted('ROLE_USER')]
class BookController extends AbstractController
{
    public function __construct(
        private readonly BookStore $bookStore,
    ) {
    }

    // BOOK - opened in the browser, kept privately by the member's browser for an hour
    #[Route(
        path: '/livre/{xref}',
        name: 'genealogy_book',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function book(string $xref): BinaryFileResponse
    {
        $book = $this->bookStore->get($xref) ?? throw $this->createNotFoundException();

        $response = new BinaryFileResponse($book);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'livre-' . $xref . '.pdf');
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }
}
