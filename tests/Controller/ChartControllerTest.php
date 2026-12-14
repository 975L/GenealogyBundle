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
use c975L\GenealogyBundle\Chart\ChartArchive;
use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Controller\ChartController;
use c975L\GenealogyBundle\Entity\Person;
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
        $this->assertCount(1, glob($this->folder . '/thumbnails/wheel/I1-*.webp') ?: []);
        $this->assertCount(1, glob($this->folder . '/prints/wheel/I1-*.pdf') ?: []);

        // The fingerprint read under the former name of the PDF, so that a preview moved to the folder of its kind is not drawn again
        $pdf = basename((glob($this->folder . '/prints/wheel/I1-*.pdf') ?: [''])[0]);
        $this->assertSame('I1-fr-' . substr(hash('sha256', 'roue-' . $pdf . '|4'), 0, 16) . '.webp', $response->getFile()->getFilename());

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
        $this->assertStringContainsString('MartinLouis-Roue-I1.pdf', (string) $poster->headers->get('Content-Disposition'));
        $this->assertStringContainsString('MartinLouis-Roue-A4-I1.pdf', (string) $sheets->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/prints/wheel/I1-*.pdf') ?: []);
        $this->assertCount(1, glob($this->folder . '/prints/wheel-a4/I1-*.pdf') ?: []);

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
        $this->assertStringContainsString('MartinLouis-Sablier-I1.pdf', (string) $poster->headers->get('Content-Disposition'));
        $this->assertStringContainsString('MartinLouis-Descendants-A4-I1.pdf', (string) $sheets->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/prints/descendants-a4/I1-*.pdf') ?: []);

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tree('ascendants', 'I999');
    }

    // The cover sheet kept as PDF under its own name, none for someone unknown
    public function testTheCoverSheetIsKept(): void
    {
        $response = $this->controller()->coverSheet('I1');

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertStringContainsString('MartinLouis-Garde-I1.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/prints/cover-sheet/I1-*.pdf') ?: []);

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->coverSheet('I999');
    }

    // The implexes of the ancestors kept as PDF under their own name, none for someone without a parent
    public function testTheImplexesOfTheAncestorsAreKept(): void
    {
        $response = $this->controller()->ancestorImplexes('I1');

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertStringContainsString('MartinLouis-Implexes-I1.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertCount(1, glob($this->folder . '/prints/implexes/I1-*.pdf') ?: []);

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->ancestorImplexes('I12');
    }

    // Every chart worth drawing with its A4 sheets when it needs them and the implexes, under the names they open with one by one, in a zip removed once sent; the book left out until drawn, then first
    #[RequiresPhpExtension('zip')]
    public function testTheArchiveOfAPerson(): void
    {
        $response = $this->controller()->archive('I1');
        $this->assertStringContainsString('attachment; filename=MartinLouis-Documents-I1.zip', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $names = [];
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $names[] = $zip->getNameIndex($index);
        }
        $zip->close();
        new Filesystem()->remove($response->getFile()->getPathname());

        $this->assertContains('MartinLouis-Roue-I1.pdf', $names);
        $this->assertContains('MartinLouis-Descendants-I1.pdf', $names);
        $this->assertContains('MartinLouis-Implexes-I1.pdf', $names);
        $this->assertContains('MartinLouis-Garde-I1.pdf', $names);
        $this->assertNotContains('MartinLouis-Livre-I1.pdf', $names);

        $book = (string) $this->chartBookStore()->path('I1');
        new Filesystem()->dumpFile($book, '%PDF-1.4');
        $this->assertSame('MartinLouis-Livre-I1.pdf', array_key_first($this->archive()->files($this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1']) ?? throw new \LogicException('No I1 in the demo tree.'))));

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->archive('I999');
    }

    // The book store the controller reads, its books in the same folder whichever instance asks
    private function chartBookStore(): BookStore
    {
        return new BookStore($this->entityManager, $this->builder(), $this->createStub(PdfGeneratorInterface::class), new LockFactory(new InMemoryStore()), TestTwig::translator(), $this->cover(''), new TagAwareAdapter(new ArrayAdapter()), $this->folder . '/prints/book', $this->folder);
    }

    // The archive of the charts kept in the test folder
    private function archive(): ChartArchive
    {
        $chartStore = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder . '/prints');

        return new ChartArchive(new ChartCatalog(TestTwig::wheelPdf(), TestTwig::treePdf(), $this->entityManager, new TagAwareAdapter(new ArrayAdapter())), $chartStore, $this->chartBookStore(), new DocumentName(TestTwig::translator()));
    }

    private function controller(): ChartController
    {
        $bookStore = $this->chartBookStore();
        $chartStore = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TagAwareAdapter(new ArrayAdapter()), $this->folder . '/prints');
        $controller = new ChartController($this->entityManager, $chartStore, new PreviewStore($chartStore, $bookStore, $this->folder . '/thumbnails'), new PrivateFileResponseFactory(), $this->archive(), new DocumentName(TestTwig::translator()));
        $container = new Container();
        $container->set('twig', TestTwig::create(null, $this->entityManager));
        $controller->setContainer($container);

        return $controller;
    }
}
