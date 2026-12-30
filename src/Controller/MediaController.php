<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The media of the tree: a file opened by a member, and its thumbnail
class MediaController extends AbstractController
{
    private const array VIEWABLE = ['gif', 'jpeg', 'jpg', 'mp3', 'mp4', 'pdf', 'png', 'webp'];

    public function __construct(
        private readonly MediaFiles $mediaFiles,
        private readonly ThumbnailStore $thumbnailStore,
        private readonly PrivateFileResponseFactoryInterface $privateFileResponseFactory,
    ) {
    }

    // FILE - a media file opened in the browser, behind the login
    #[IsGranted('ROLE_USER')]
    #[Route(
        path: '/document/{path}',
        name: 'genealogy_media_file',
        requirements: ['path' => Requirement::CATCH_ALL],
        methods: ['GET']
    )]
    public function open(string $path): Response
    {
        // Only what a browser shows, never another file the media folder may hold
        $file = \in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::VIEWABLE, true) ? $this->mediaFiles->resolve($path) : null;

        return $this->cachedPrivately(null !== $file ? $this->privateFileResponseFactory->createInlineResponse($file) : null);
    }

    // Thumbnail guarded by a signed url rather than the session, so many thumbnails do not load the member each time
    #[IsSignatureValid]
    #[Route(
        path: '/vignette/{path}',
        name: 'genealogy_media_thumbnail',
        requirements: ['path' => Requirement::CATCH_ALL],
        methods: ['GET']
    )]
    public function thumbnail(string $path): Response
    {
        $thumbnail = $this->thumbnailStore->get($path);

        return $this->cachedPrivately(null !== $thumbnail ? $this->privateFileResponseFactory->createInlineResponse($thumbnail) : null);
    }

    // Private and cached one hour; a header stops the session listener from zeroing max-age on BinaryFileResponse
    private function cachedPrivately(?BinaryFileResponse $response): BinaryFileResponse
    {
        if (null === $response) {
            throw $this->createNotFoundException();
        }

        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }
}
