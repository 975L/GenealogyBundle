<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\GenealogyBundle\Mcp\DocumentMcpProvider;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// The documents and saves read as a member browses them, nothing written
class DocumentMcpProviderTest extends TestCase
{
    use RefusingGuardTrait;

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/genealogy-mcp-documents-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->project . '/media/Records/item-1.jpg', 'record');
        $filesystem->dumpFile($this->project . '/media/Records/item-1.txt', 'Transcribed');
        $filesystem->dumpFile($this->project . '/media/Photos/item-2.png', 'photo');
        $filesystem->dumpFile($this->project . '/exports/item.ged', 'save');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    public function testTheToolsOnlyRead(): void
    {
        $tools = iterator_to_array($this->provider()->getMcpTools(), false);

        $this->assertSame(['genealogy_document_list', 'genealogy_document_get', 'genealogy_export_list'], array_map(static fn ($tool): string => $tool->name, $tools));
        $this->assertSame([], array_filter($tools, static fn ($tool): bool => $tool->writes));
    }

    public function testTheFoldersTheirDocumentsAndTheSearch(): void
    {
        $provider = $this->provider();

        $this->assertSame([['folder' => 'Photos', 'documents' => 1], ['folder' => 'Records', 'documents' => 1]], $provider->list()['folders']);
        $this->assertSame([['folder' => 'Records', 'name' => 'item-1.jpg', 'path' => 'Records/item-1.jpg', 'size' => 6, 'transcribed' => true]], $provider->list('records')['items']);
        $this->assertSame(['Photos/item-2.png'], array_column($provider->list(null, 'ITEM-2')['items'], 'path'));
        $this->assertSame('Transcribed', $provider->get('Records', 'item-1.jpg')['transcription']);
        $this->assertSame(['item.ged'], array_column($provider->exports(), 'name'));
    }

    // A document deep in the folders or outside any is listed with the path it has in the media folder
    public function testTheDocumentsAtAnyDepth(): void
    {
        foreach (['item-3.png', 'Export/Records/item-4.png'] as $path) {
            new Filesystem()->dumpFile($this->project . '/media/' . $path, 'photo');
        }
        $provider = $this->provider();

        $this->assertSame(['Export/Records', 'Photos', 'Records', '-'], array_column($provider->list()['folders'], 'folder'));
        $this->assertSame(['item-3.png'], array_column($provider->list('-')['items'], 'path'));
        $this->assertSame(['Export/Records/item-4.png'], array_column($provider->list('Export', 'item')['items'], 'path'));
        $this->assertSame('item-3.png', $provider->get('-', 'item-3.png')['path']);
    }

    public function testAnUnknownFolderOrDocumentIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->get('Records', 'item-1.txt');
    }

    public function testTheRoleIsAsked(): void
    {
        $this->provider($this->refusingGuard())->list('unknown');
    }

    private function provider(?McpGuard $guard = null): DocumentMcpProvider
    {
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media', 'genealogy-exports-folder' => 'exports']), $this->project);

        return new DocumentMcpProvider(new DocumentLibrary($mediaFiles), $mediaFiles, $guard ?? $this->createStub(McpGuard::class));
    }
}
