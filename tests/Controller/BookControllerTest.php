<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Controller\BookController;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

// A book not drawn yet gets the waiting page, reloading itself, and is drawn once that page has left; drawn, it is handed over
#[RequiresPhpExtension('pdo_sqlite')]
class BookControllerTest extends BookTestCase
{
    private string $folder;
    private EventDispatcher $eventDispatcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-books-' . bin2hex(random_bytes(4));
        $this->eventDispatcher = new EventDispatcher();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    public function testTheWaitingPageThenTheBook(): void
    {
        $controller = $this->controller();
        $waiting = $controller->book('I1');
        $this->assertSame('1', $waiting->headers->get('Refresh'));
        $this->assertStringContainsString('<progress max="3" value="1"', (string) $waiting->getContent());

        $this->eventDispatcher->dispatch(new TerminateEvent($this->createStub(HttpKernelInterface::class), new Request(), new Response()), KernelEvents::TERMINATE);

        $this->assertInstanceOf(BinaryFileResponse::class, $controller->book('I1'));
    }

    public function testSomeoneUnknownHasNoBook(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->book('I999');
    }

    // The address of the sheet printed alone sends to the book for good, which opens with that sheet
    public function testTheSheetAddressLeadsToTheBook(): void
    {
        $response = $this->controller()->sheet('I1');

        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('/genealogy_book/I1', $response->getTargetUrl());
    }

    private function controller(): BookController
    {
        $pdfGenerator = $this->createStub(PdfGeneratorInterface::class);
        $pdfGenerator->method('renderHtml')->willReturn('%PDF-item-1');
        $store = $this->bookStore($pdfGenerator, $this->folder);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $controller = new BookController($store, new PersonRepository($registry), $this->eventDispatcher, new NullLogger(), new DocumentName(TestTwig::translator()));
        $container = new Container();
        $container->set('twig', TestTwig::create());
        $container->set('router', TestTwig::urlGenerator());
        $controller->setContainer($container);

        return $controller;
    }
}
