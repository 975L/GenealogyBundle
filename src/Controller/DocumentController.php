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
            'folders' => $this->documentLibrary->folders(),
            'query' => $q,
        ]));
    }

    // FOLDER - its documents, a page at a time, and the search inside it
    #[Route(
        path: '/documents/{folder}',
        name: 'genealogy_document_folder',
        requirements: ['folder' => '[^/]+'],
        methods: ['GET']
    )]
    public function folder(Request $request, string $folder, #[MapQueryParameter] string $q = ''): Response
    {
        $name = $this->documentLibrary->folder($folder) ?? throw $this->createNotFoundException();

        return $this->noStore($this->render('@c975LGenealogy/document/folder.html.twig', [
            'folder' => $name,
            'documents' => $this->paginator->paginate($this->documentLibrary->files($name), $this->paginator->getPage($request->query), self::PER_PAGE),
            'query' => $q,
        ]));
    }

    // DOCUMENT - its thumbnail and file, its transcription, the people of the tree it is attached to, and the documents around it
    #[Route(
        path: '/documents/{folder}/{name}',
        name: 'genealogy_document',
        requirements: ['folder' => '[^/]+', 'name' => '[^/]+'],
        methods: ['GET']
    )]
    public function document(MediaPeople $mediaPeople, string $folder, string $name): Response
    {
        $neighbours = $this->documentLibrary->neighbours($folder, $name);
        if (null === $neighbours['current']) {
            throw $this->createNotFoundException();
        }
        $folder = (string) $this->documentLibrary->folder($folder);
        $tree = $mediaPeople->ofPath($folder . '/' . $name);

        return $this->noStore($this->render('@c975LGenealogy/document/document.html.twig', [
            'folder' => $folder,
            'neighbours' => $neighbours,
            'path' => $folder . '/' . $name,
            // The note written on the media in the genealogy software first, the text file beside it otherwise
            'transcription' => $tree['media']?->getNote() ?: $this->documentLibrary->transcription($folder, $name),
            'people' => $tree['people'],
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
