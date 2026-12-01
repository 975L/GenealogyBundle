<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig\Components;

use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Twig\Components\DocumentSearchComponent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// The documents found as the member types, in all folders or in one, nothing for a visitor
class DocumentSearchComponentTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-document-search-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->project . '/media/Records/item-1.jpg', 'record');
        $filesystem->dumpFile($this->project . '/media/Photos/item-2.jpg', 'photo');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testTheDocumentsFoundAsTheMemberTypes(): void
    {
        $component = $this->component(true);
        $component->query = 'ÎTEM';
        $this->assertCount(2, $component->getFound());

        $component->folder = 'Photos';
        $this->assertSame(['Photos'], array_column($component->getFound(), 'folder'));

        $visitor = $this->component(false);
        $visitor->query = 'item';
        $this->assertSame([], $visitor->getFound());
    }

    private function component(bool $member): DocumentSearchComponent
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($member);

        return new DocumentSearchComponent(new DocumentLibrary(new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media']), $this->project)), $authorizationChecker);
    }
}
