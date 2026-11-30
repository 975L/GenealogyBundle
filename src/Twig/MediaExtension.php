<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Media\ThumbnailStore;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

// The addresses of the media a page shows
class MediaExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
    ) {
    }

    // The signed address of a media's thumbnail, null when none can be drawn. Valid until the end of the next hour rather than for a fixed length, so that the address stays the same across the renders of the hour and the browser keeps the thumbnail in its cache
    #[AsTwigFunction('genealogy_thumbnail_url')]
    public function thumbnailUrl(string $path): ?string
    {
        if (!ThumbnailStore::canDraw($path)) {
            return null;
        }

        $signedUrl = $this->uriSigner->sign(
            $this->urlGenerator->generate('genealogy_media_thumbnail', ['path' => $path], UrlGeneratorInterface::ABSOLUTE_URL),
            (intdiv(time(), 3600) + 2) * 3600
        );

        // Without scheme nor host: the signature is checked against those the request comes with, and a relative address cannot turn into mixed content behind a proxy ending https
        return parse_url($signedUrl, PHP_URL_PATH) . '?' . parse_url($signedUrl, PHP_URL_QUERY);
    }
}
