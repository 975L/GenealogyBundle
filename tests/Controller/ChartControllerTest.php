<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Controller\ChartController;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use c975L\UiBundle\Service\PrivateFileResponseFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The previews of the documents drawn for a person, the reliability page of their ancestors, and none for someone the tree does not hold
#[RequiresPhpExtension('pdo_sqlite')]
class ChartControllerTest extends BookTestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-previews-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    public function testTheReliabilityPage(): void
    {
        $response = $this->controller()->reliability('I1');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('id="generation-1"', (string) $response->getContent());
    }

    public function testSomeoneUnknownHasNoReliabilityPage(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->reliability('I999');
    }

    // The wheel's first page drawn once and kept, a book not drawn yet an empty picture never kept
    #[RequiresPhpExtension('imagick')]
    public function testThePreviews(): void
    {
        $response = $this->controller()->preview('roue', 'I1');
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame('image/webp', mime_content_type($response->getFile()->getPathname()));
        $this->assertCount(1, glob($this->folder . '/apercus/roue-I1-*.webp') ?: []);
        $this->assertCount(1, glob($this->folder . '/livres/roue-I1-*.pdf') ?: []);

        $book = $this->controller()->preview('livre', 'I1');
        $this->assertSame('image/gif', $book->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $book->headers->get('Cache-Control'));
        $this->assertSame('image/gif', $this->controller()->preview('roue', 'I999')->headers->get('Content-Type'));
    }

    // The wheels kept as PDF beside the books, drawn once, and none for someone the tree does not hold
    public function testTheWheelsAreKept(): void
    {
        $poster = $this->controller()->wheel('I1');
        $sheets = $this->controller()->wheelSheets('I1');

        $this->assertInstanceOf(BinaryFileResponse::class, $poster);
        $this->assertSame('application/pdf', mime_content_type($poster->getFile()->getPathname()));
        $this->assertStringContainsString('roue-I1.pdf', (string) $poster->headers->get('Content-Disposition'));
        $this->assertStringContainsString('roue-I1-a4.pdf', (string) $sheets->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/livres/roue-I1-*.pdf') ?: []);
        $this->assertCount(1, glob($this->folder . '/livres/roue-a4-I1-*.pdf') ?: []);

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->wheel('I999');
    }

    // The trees kept as PDF under their own names, and none for someone the tree does not hold
    public function testTheTreesAreKept(): void
    {
        $poster = $this->controller()->tree('sablier', 'I1');
        $sheets = $this->controller()->treeSheets('descendants', 'I1');

        $this->assertInstanceOf(BinaryFileResponse::class, $poster);
        $this->assertSame('application/pdf', mime_content_type($poster->getFile()->getPathname()));
        $this->assertStringContainsString('sablier-I1.pdf', (string) $poster->headers->get('Content-Disposition'));
        $this->assertStringContainsString('descendants-I1-a4.pdf', (string) $sheets->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/livres/descendants-a4-I1-*.pdf') ?: []);

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tree('ascendants', 'I999');
    }

    private function controller(): ChartController
    {
        $pdfGenerator = $this->createStub(PdfGeneratorInterface::class);
        $bookStore = new BookStore($this->entityManager, $this->builder(), $pdfGenerator, new LockFactory(new InMemoryStore()), TestTwig::translator(), $this->cover(''), new TagAwareAdapter(new ArrayAdapter()), $this->folder . '/livres', $this->folder);
        $chartStore = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), $this->folder . '/livres');
        $controller = new ChartController($this->entityManager, $chartStore, new PreviewStore($chartStore, $bookStore, $this->folder . '/apercus'), new PrivateFileResponseFactory());
        $container = new Container();
        $container->set('twig', TestTwig::create(null, $this->entityManager));
        $controller->setContainer($container);

        return $controller;
    }
}
