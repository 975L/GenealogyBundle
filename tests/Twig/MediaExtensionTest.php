<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\MediaExtension;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

// The address of a thumbnail is signed, relative, and only given for a media a thumbnail can be drawn of
#[RequiresPhpExtension('imagick')]
class MediaExtensionTest extends TestCase
{
    public function testTheAddressIsSignedAndRelative(): void
    {
        $signer = new UriSigner('test-secret');
        $url = (string) new MediaExtension(TestTwig::urlGenerator(), $signer)->thumbnailUrl('Photos/item-1.jpg');

        $this->assertStringStartsWith('/genealogy_media_thumbnail/Photos/item-1.jpg?', $url);
        $this->assertTrue($signer->checkRequest(Request::create('https://example.test' . $url)));
    }

    public function testNoAddressForAMediaWithoutThumbnail(): void
    {
        $this->assertNull(new MediaExtension(TestTwig::urlGenerator(), new UriSigner('test-secret'))->thumbnailUrl('Divers/notes.txt'));
    }
}
