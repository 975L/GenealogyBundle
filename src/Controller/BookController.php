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
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The printable book of a person, drawn on demand and kept until the tree changes what it shows: drawn after a waiting page is sent, which reloads itself every second to follow the steps, then hands the book over
#[IsGranted('ROLE_USER')]
class BookController extends AbstractController
{
    public function __construct(
        private readonly BookStore $bookStore,
        private readonly PersonRepository $personRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
        private readonly DocumentName $documentName,
    ) {
    }

    // BOOK - the book when it is drawn, the waiting page while it is, its drawing started when neither
    #[Route(
        path: '/livre/{xref}',
        name: 'genealogy_book',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function book(string $xref): Response
    {
        $person = $this->personRepository->findOneByXref($xref) ?? throw $this->createNotFoundException();
        $step = $this->bookStore->step($xref);
        if (null === $step) {
            $book = $this->bookStore->path($xref) ?? throw $this->createNotFoundException();
            if (is_file($book)) {
                return $this->pdf($book, $person);
            }

            // Drawn once the waiting page has left, the session already written so that the reloads are not held behind it
            $this->eventDispatcher->addListener(KernelEvents::TERMINATE, fn () => $this->draw($xref));
            $step = BookStore::STEPS[0];
        }

        $response = $this->render('@c975LGenealogy/book/waiting.html.twig', [
            'person' => $person,
            'step' => $step,
            'steps' => BookStore::STEPS,
        ]);
        if (BookStore::FAILED !== $step) {
            $response->headers->set('Refresh', '1');
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    // RETRY - a failed drawing forgotten, the book asked for again
    #[Route(
        path: '/livre/{xref}/reessayer',
        name: 'genealogy_book_retry',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['POST']
    )]
    public function retry(Request $request, string $xref): RedirectResponse
    {
        if ($this->isCsrfTokenValid('genealogy_book', $request->request->getString('_token'))) {
            $this->bookStore->forget($xref);
        }

        return $this->redirectToRoute('genealogy_book', ['xref' => $xref]);
    }

    // SHEET - the address of the sheet printed alone, given up for the book which opens with that sheet, sent there for good
    #[Route(
        path: '/personne/{xref}/pdf',
        name: 'genealogy_person_pdf',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function sheet(string $xref): RedirectResponse
    {
        return $this->redirectToRoute('genealogy_book', ['xref' => $xref], Response::HTTP_MOVED_PERMANENTLY);
    }

    // The book opened in the browser under its own file name, kept privately by the member's browser for an hour
    private function pdf(string $book, Person $person): BinaryFileResponse
    {
        $response = new BinaryFileResponse($book);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $this->documentName->of(ChartStore::BOOK, $person));
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    // A failure left to the waiting page, which shows it, and to the log rather than to a response already sent
    private function draw(string $xref): void
    {
        try {
            $this->bookStore->get($xref);
        } catch (\Throwable $exception) {
            $this->logger->error('The book of {xref} could not be drawn: {message}', ['xref' => $xref, 'message' => $exception->getMessage()]);
        }
    }
}
