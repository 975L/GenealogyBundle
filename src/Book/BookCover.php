<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\UiBundle\Entity\Block;
use c975L\UiBundle\Repository\SharedBlockRepository;
use c975L\UiBundle\Service\BlockCacheInvalidator;
use c975L\UiBundle\Twig\OwnedBlocksExtension;
use c975L\UiBundle\Twig\SharedBlockExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// The cover of the books, composed in the back office as the shared block "genealogy-book-cover": its text as written, its pictures inlined as JPEG so that the PDF engine needs no web server and a picture replaced changes the book's fingerprint
class BookCover
{
    public const string SLUG = 'genealogy-book-cover';

    // Width a cover picture is narrowed to, enough for a printed A4
    private const int WIDTH = 1200;

    public function __construct(
        private readonly SharedBlockExtension $sharedBlocks,
        private readonly SharedBlockRepository $sharedBlockRepository,
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicFolder,
    ) {
    }

    // The cover's HTML, empty while the shared block does not exist; what varies from one request to the next (nonce, responsive variants) taken off so that it does not change the fingerprint
    public function html(): string
    {
        $html = $this->sharedBlocks->renderSharedBlock(self::SLUG);
        $html = (string) preg_replace(['/\snonce="[^"]*"/i', '#<source\b[^>]*>#i', '/\s(?:srcset|sizes|loading|decoding|fetchpriority)="[^"]*"/i'], '', $html);

        return (string) preg_replace_callback('/(<img\b[^>]*\bsrc=")(\/[^"]+)"/i', fn (array $match): string => $match[1] . $this->inline($match[2]) . '"', $html);
    }

    // What a cached fingerprint of the cover is kept under: the shared block's id for the key, so that creating it makes a new entry, and the tags its blocks are emptied by when they are edited, added, removed or the whole blocks cache cleared
    /** @return array{key: string, tags: list<string>} */
    public function cacheScope(): array
    {
        $sharedBlock = $this->sharedBlockRepository->findOneBySlug(self::SLUG);
        if (null === $sharedBlock) {
            return ['key' => 'none', 'tags' => [BlockCacheInvalidator::CACHE_TAG_ALL]];
        }

        $blocks = array_map(static fn (Block $block): string => 'block_' . $block->getId(), array_values($sharedBlock->getBlocks()->toArray()));

        return ['key' => (string) $sharedBlock->getId(), 'tags' => [BlockCacheInvalidator::CACHE_TAG_ALL, OwnedBlocksExtension::ownerTag($sharedBlock), ...$blocks]];
    }

    // A picture of the site as a data url, its address left as it is when it is no file of the public folder or cannot be read
    private function inline(string $src): string
    {
        $public = realpath($this->publicFolder);
        $file = realpath($this->publicFolder . rawurldecode((string) parse_url($src, PHP_URL_PATH)));
        if (false === $public || false === $file || !str_starts_with($file, $public . '/') || !ThumbnailStore::canDraw($file)) {
            return $src;
        }

        try {
            return 'data:image/jpeg;base64,' . base64_encode(ThumbnailStore::jpeg($file, self::WIDTH)->getImageBlob());
        } catch (\ImagickException) {
            return $src;
        }
    }
}
