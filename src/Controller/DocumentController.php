<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\MediaPeople;
use c975L\UiBundle\Service\Paginator;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The documents of the media folder browsed by the members, folder by folder or by a part of their name, and the saves they download
#[IsGranted('ROLE_USER')]
class DocumentController extends AbstractController
{
    // Documents a page of a folder draws, the next ones coming as the member scrolls
    public const int PER_PAGE = 30;

    // What a save may be opened in place as, anything else being downloaded
    private const array VIEWABLE = ['pdf'];

    public function __construct(
        private readonly DocumentLibrary $documentLibrary,
        private readonly MediaFiles $mediaFiles,
        private readonly Paginator $paginator,
        private readonly PrivateFileResponseFactoryInterface $privateFileResponseFactory,
    ) {
    }

    // DOCUMENTS - the folders and the search across all of them
    #[Route(
        path: '/documents',
        name: 'genealogy_documents',
        methods: ['GET']
    )]
    public function documents(#[MapQueryParameter] string $q = ''): Response
    {
        return $this->noStore($this->render('@c975LGenealogy/document/documents.html.twig', [
            'folders' => $this->documentLibrary->children(),
            'query' => $q,
        ]));
    }

    // DOCUMENT - named by the extensions of ThumbnailStore::EXTENSIONS, which tell it from a folder: its thumbnail and file, the source citing it with the addresses it holds, its transcription, and the people of the tree it is attached to
    #[Route(
        path: '/documents/{folder}/{name}',
        name: 'genealogy_document',
        requirements: ['folder' => Requirement::CATCH_ALL, 'name' => '[^/]+\.(?i:gif|jpeg|jpg|pdf|png|webp)'],
        methods: ['GET']
    )]
    public function document(Request $request, MediaPeople $mediaPeople, string $folder, string $name): Response
    {
        $file = $this->documentLibrary->file($folder, $name);
        if (null === $file) {
            // A folder may be named as a file is ("Scans.pdf")
            return $this->folder($request, $folder . '/' . $name, $request->query->getString('q'));
        }
        $folder = (string) $this->documentLibrary->folder($folder);
        $name = $file->getFilename();
        $path = DocumentLibrary::path($folder, $name);
        $tree = $mediaPeople->ofPath($path);

        return $this->noStore($this->render('@c975LGenealogy/document/document.html.twig', [
            'folder' => $folder,
            'file' => $file,
            'path' => $path,
            'transcription' => $this->documentLibrary->transcription($folder, $name),
            'cited' => $this->documentLibrary->citation($folder, $name),
            'people' => $tree['people'],
        ]));
    }

    // FOLDER - its sub-folders, its documents, a page at a time, and the search inside it and them; declared after the document, whose address a folder named by its whole path would take
    #[Route(
        path: '/documents/{folder}',
        name: 'genealogy_document_folder',
        requirements: ['folder' => Requirement::CATCH_ALL],
        methods: ['GET']
    )]
    public function folder(Request $request, string $folder, #[MapQueryParameter] string $q = ''): Response
    {
        // The catch-all takes the slash closing an address, which the router no longer redirects
        $name = $this->documentLibrary->folder(rtrim($folder, '/')) ?? throw $this->createNotFoundException();

        return $this->noStore($this->render('@c975LGenealogy/document/folder.html.twig', [
            'folder' => $name,
            'folders' => $this->documentLibrary->children($name),
            'documents' => $this->paginator->paginate($this->documentLibrary->files($name), $this->paginator->getPage($request->query), self::PER_PAGE),
            'query' => $q,
        ]));
    }

    // SAVE - a save or export of the genealogy software, downloaded, or opened in place for a report
    #[Route(
        path: '/sauvegarde/{name}',
        name: 'genealogy_export',
        requirements: ['name' => '[^/]+'],
        methods: ['GET']
    )]
    public function export(string $name): Response
    {
        $file = $this->mediaFiles->resolveExport($name) ?? throw $this->createNotFoundException();
        $response = \in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::VIEWABLE, true)
            ? $this->privateFileResponseFactory->createInlineResponse($file)
            : $this->privateFileResponseFactory->createDownloadResponse($file, basename($file));
        if (null === $response) {
            throw $this->createNotFoundException();
        }

        // Private and kept an hour by the member's own browser, never by an intermediary, the session listener told to leave it so
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    // A listing kept by the browser outlives the documents it was drawn from, and the scroll would then append a page of another listing
    private function noStore(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
