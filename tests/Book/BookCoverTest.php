<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\BookCover;
use c975L\UiBundle\Entity\Block;
use c975L\UiBundle\Entity\SharedBlock;
use c975L\UiBundle\Repository\SharedBlockRepository;
use c975L\UiBundle\Service\BlockCacheInvalidator;
use c975L\UiBundle\Twig\OwnedBlocksExtension;
use c975L\UiBundle\Twig\SharedBlockExtension;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Filesystem\Filesystem;

// The cover keeps the text written in the back office, its pictures inlined, what changes at each request taken off
#[RequiresPhpExtension('pdo_sqlite')]
class BookCoverTest extends BookTestCase
{
    #[RequiresPhpExtension('imagick')]
    public function testAPictureOfTheSiteIsInlinedAsJpeg(): void
    {
        $public = sys_get_temp_dir() . '/genealogy-public-' . bin2hex(random_bytes(4));
        $image = new \Imagick();
        $image->newImage(20, 10, 'red');
        $image->setImageFormat('png');
        new Filesystem()->dumpFile($public . '/medias/item-1.png', $image->getImageBlob());

        $html = $this->cover('<picture><source srcset="/medias/item-1.webp"><img src="/medias/item-1.png?v=1" alt="item-1" loading="lazy"></picture><p nonce="abc">item-2</p>', $public)->html();
        new Filesystem()->remove($public);

        $this->assertStringContainsString('<img src="data:image/jpeg;base64,', $html);
        $this->assertStringNotContainsString('<source', $html);
        $this->assertStringNotContainsString('loading=', $html);
        $this->assertStringContainsString('<p>item-2</p>', $html);
    }

    // A picture outside the public folder or missing keeps its address
    public function testAnOutsidePictureIsLeftAsItIs(): void
    {
        $html = $this->cover('<img src="/../../etc/passwd"><img src="/missing.png">', sys_get_temp_dir())->html();

        $this->assertSame('<img src="/../../etc/passwd"><img src="/missing.png">', $html);
    }

    public function testNoSharedBlockGivesNoCover(): void
    {
        $this->assertSame('', $this->cover('')->html());
    }

    // The cover is cached under the id of its shared block and emptied by the tags of its blocks, the whole blocks cache cleared included
    public function testTheCacheScopeOfTheCover(): void
    {
        $block = new Block();
        new \ReflectionProperty(Block::class, 'id')->setValue($block, 7);
        $sharedBlock = new SharedBlock()->addBlock($block);
        new \ReflectionProperty(SharedBlock::class, 'id')->setValue($sharedBlock, 3);
        $repository = $this->createStub(SharedBlockRepository::class);
        $repository->method('findOneBySlug')->willReturn($sharedBlock);

        $scope = new BookCover($this->createStub(SharedBlockExtension::class), $repository, '/nowhere')->cacheScope();

        $this->assertSame(['key' => '3', 'tags' => [BlockCacheInvalidator::CACHE_TAG_ALL, OwnedBlocksExtension::ownerTag($sharedBlock), 'block_7']], $scope);
        $this->assertSame(['key' => 'none', 'tags' => [BlockCacheInvalidator::CACHE_TAG_ALL]], $this->cover('')->cacheScope());
    }
}
