<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Controller\DocumentController;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Service\MediaPeople;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Service\Paginator;
use c975L\UiBundle\Service\PrivateFileResponseFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

// The documents browsed by folder and by name, a document with its transcription and its people, and the saves downloaded
#[RequiresPhpExtension('pdo_sqlite')]
class DocumentControllerTest extends BookTestCase
{
    private string $project;

    private MediaFiles $mediaFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = sys_get_temp_dir() . '/genealogy-documents-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        for ($i = 1; $i <= 32; ++$i) {
            $filesystem->dumpFile(\sprintf('%s/media/Records/item-%02d.pdf', $this->project, $i), 'record');
        }
        $filesystem->dumpFile($this->project . '/media/Records/item-02.txt', 'Written beside');
        $filesystem->dumpFile($this->project . '/exports/item.ged', 'save');
        $filesystem->dumpFile($this->project . '/exports/item.pdf', 'report');
        $this->mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media', 'genealogy-exports-folder' => 'exports']), $this->project);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    // The search first, then the folders under it as in the block « Documents », whose margin is set above them
    public function testTheFoldersAndTheSearch(): void
    {
        $html = (string) $this->controller()->documents('ITEM-1')->getContent();

        $this->assertStringContainsString('/genealogy_document_folder/Records', $html);
        $this->assertStringContainsString('item-10.pdf', $html);
        $this->assertStringNotContainsString('item-02.pdf', $html);
        $this->assertGreaterThan(strpos($html, 'role="search"'), strpos($html, 'genealogy-document-folders'));
    }

    // A folder is drawn a page at a time, read in any case, and an unknown one has no page
    public function testAFolderPageByPage(): void
    {
        $response = $this->controller()->folder(new Request(), 'records');
        $html = (string) $response->getContent();

        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('item-30.pdf', $html);
        $this->assertStringNotContainsString('item-31.pdf', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringContainsString('<li><a href="/genealogy_documents/">Documents</a></li>', $html);
        $this->assertStringContainsString('<li aria-current="page">Records</li>', $html);
        $this->assertStringContainsString('item-31.pdf', (string) $this->controller()->folder(new Request(['p' => 2]), 'Records')->getContent());

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->folder(new Request(), '..');
    }

    // A folder opens its sub-folders, the breadcrumb leading back to each of those above, and the documents outside any folder have theirs
    public function testTheFoldersInsideAFolder(): void
    {
        foreach (['Export/1900/item-40.pdf', 'item-41.pdf'] as $path) {
            new Filesystem()->dumpFile($this->project . '/media/' . $path, 'content');
        }

        $html = (string) $this->controller()->folder(new Request(), 'export')->getContent();
        $this->assertStringContainsString('<a class="btn btn-primary" href="/genealogy_document_folder/Export/1900">1900</a>', $html);
        $this->assertStringNotContainsString('id="documents"', $html);

        $html = (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'export/1900', 'item-40.pdf')->getContent();
        $this->assertStringContainsString('<li><a href="/genealogy_document_folder/Export">Export</a></li>', $html);
        $this->assertStringContainsString('<li><a href="/genealogy_document_folder/Export/1900">1900</a></li>', $html);

        $this->assertStringContainsString('href="/genealogy_document_folder/-">Hors dossier</a>', (string) $this->controller()->documents()->getContent());
        $this->assertStringContainsString('href="/genealogy_document/-/item-41.pdf"', (string) $this->controller()->folder(new Request(), '-')->getContent());
        $this->assertStringContainsString('/genealogy_media_file/item-41.pdf', (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), '-', 'item-41.pdf')->getContent());

        // An address closed by a slash opens its folder
        $this->assertStringContainsString('/genealogy_document_folder/Export/1900', (string) $this->controller()->folder(new Request(), 'Export/')->getContent());

        // A folder named as a file is
        new Filesystem()->dumpFile($this->project . '/media/Export/Scans.pdf/item-42.pdf', 'content');
        $this->assertStringContainsString('item-42.pdf', (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'Export', 'Scans.pdf')->getContent());
    }

    // The addresses as the router reads them: a document told from a folder by its extension, at any depth
    #[TestWith(['/documents/Records', 'genealogy_document_folder', 'Records'])]
    #[TestWith(['/documents/Export/Records/1900', 'genealogy_document_folder', 'Export/Records/1900'])]
    #[TestWith(['/documents/records/item-1.JPG', 'genealogy_document', 'records'])]
    #[TestWith(['/documents/Export/Records/item-1.pdf', 'genealogy_document', 'Export/Records'])]
    #[TestWith(['/documents/-/item-1.pdf', 'genealogy_document', '-'])]
    #[TestWith(['/documents/%C3%89t%C3%A9/item-1.pdf', 'genealogy_document', 'Été'])]
    public function testTheAddresses(string $url, string $route, string $folder): void
    {
        $routes = new AttributeRouteControllerLoader()->load(DocumentController::class);
        $match = new UrlMatcher($routes, new RequestContext())->match($url);

        $this->assertSame([$route, $folder], [$match['_route'], $match['folder']]);
        $this->assertSame($url, new UrlGenerator($routes, new RequestContext())->generate($route, array_intersect_key($match, ['folder' => true, 'name' => true])));
        // Every kind of document has its page
        foreach (ThumbnailStore::EXTENSIONS as $extension) {
            $this->assertSame('genealogy_document', new UrlMatcher($routes, new RequestContext())->match('/documents/a/b.' . $extension)['_route']);
        }
    }

    // The note of the media in the tree comes before the text file, and the people it is attached to are linked
    public function testADocumentWithItsTranscriptionAndPeople(): void
    {
        $media = new Media('O9')->setPath('Records/item-01.pdf')->setNote('Noted in the software');
        $this->entityManager->persist($media);
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->replaceMedia([$media]);
        $this->entityManager->flush();

        $first = (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'records', 'item-01.pdf')->getContent();
        $this->assertStringContainsString('Noted in the software', $first);
        $this->assertStringContainsString('/genealogy_person/' . TestEntityManager::uidOf($this->entityManager, 'I1'), $first);
        $this->assertStringNotContainsString('/genealogy_document/Records/item-02.pdf', $first);
        $this->assertStringContainsString('class="genealogy-document__file" href="/genealogy_media_file/', $first);
        $this->assertStringNotContainsString('<span class="btn btn-primary">', $first);
        $this->assertStringContainsString('<li><a href="/genealogy_documents/">Documents</a></li>', $first);
        $this->assertStringContainsString('<li aria-current="page">item-01.pdf</li>', $first);
        $this->assertStringContainsString('Written beside', (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'Records', 'item-02.pdf')->getContent());

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'records', 'item-02.txt');
    }

    // The note of a citation carrying the scan of a record is the transcription of its page, shared by the PDF of the same record; a picture is read on the page and opens over it
    public function testTheTranscriptionOfACitationAndThePictureZoomed(): void
    {
        new Filesystem()->dumpFile($this->project . '/media/Records/item-40.jpg', 'scan');
        $this->entityManager->persist(new Media('O40')->setPath('Records/item-40.jpg'));
        $this->entityManager->persist(new Source('S1')->setTitle('Parish register'));
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setCitations([['source' => 'S1', 'page' => 'Act 9 https://records.example.org/act/9', 'note' => 'Cited in the software', 'media' => 'O40']]);
        $this->entityManager->flush();

        $picture = (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'records', 'item-40.jpg')->getContent();
        $this->assertStringContainsString('Cited in the software', $picture);
        // The page of the act holds the whole reference of its citation, its addresses named by their website
        $this->assertStringContainsString('<p class="genealogy-document__source">', $picture);
        $this->assertStringContainsString('Parish register', $picture);
        $this->assertStringContainsString('<a href="https://records.example.org/act/9" rel="noreferrer noopener" target="_blank">records.example.org</a>', $picture);
        $this->assertStringContainsString('data-controller="imageZoom"', $picture);
        $this->assertStringNotContainsString('imageZoom', (string) $this->controller()->document(new Request(), new MediaPeople($this->entityManager), 'records', 'item-01.pdf')->getContent());
    }

    // A save is downloaded, a report opened in place, both kept by the member's browser alone
    public function testTheSaves(): void
    {
        $save = $this->controller()->export('item.ged');
        $this->assertInstanceOf(BinaryFileResponse::class, $save);
        $this->assertStringStartsWith(ResponseHeaderBag::DISPOSITION_ATTACHMENT, (string) $save->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', (string) $save->headers->get('Cache-Control'));
        $this->assertStringStartsWith(ResponseHeaderBag::DISPOSITION_INLINE, (string) $this->controller()->export('item.pdf')->headers->get('Content-Disposition'));

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->export('../media/Records/item-01.pdf');
    }

    private function controller(): DocumentController
    {
        $requestStack = new RequestStack([new Request(attributes: ['_route' => 'genealogy_document_folder', '_route_params' => ['folder' => 'records']])]);
        $controller = new DocumentController(new DocumentLibrary($this->mediaFiles, new TranscriptionIndex($this->entityManager)), $this->mediaFiles, new Paginator($requestStack), new PrivateFileResponseFactory());
        $container = new Container();
        $container->set('twig', TestTwig::create($this->mediaFiles, $this->entityManager));
        $controller->setContainer($container);

        return $controller;
    }
}
