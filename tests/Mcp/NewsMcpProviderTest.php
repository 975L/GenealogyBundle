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
use c975L\GenealogyBundle\Mcp\NewsMcpProvider;
use c975L\GenealogyBundle\Service\NewsFinder;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The news listed, read, added and written as on their screen, the tool names of the site kept
#[RequiresPhpExtension('pdo_sqlite')]
class NewsMcpProviderTest extends BookTestCase
{
    public function testTheToolsKeepTheirNames(): void
    {
        $this->assertSame(['news_list', 'news_get', 'news_create', 'news_edit'], array_map(static fn ($tool): string => $tool->name, iterator_to_array($this->provider()->getMcpTools(), false)));
        $this->assertSame('news', $this->provider()->getMcpKey());
    }

    public function testANewsIsAddedWrittenAndListed(): void
    {
        $provider = $this->provider();
        $news = $provider->create(' item-1 ', '2026-01-31', '/catalog');
        $this->assertSame(['id' => 1, 'date' => '2026-01-31', 'content' => 'item-1', 'url' => '/catalog'], $news);

        $edited = $provider->edit(1, content: 'item-2', url: '');
        $this->assertSame('item-2', $edited['content']);
        $this->assertNull($edited['url']);
        $this->assertSame(1, $provider->list()['total']);
        $this->assertSame('item-2', $provider->get(1)['content']);
    }

    public function testAWrongDayIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->create('item-1', '2026-02-30');
    }

    public function testAnUnknownNewsIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->get(999);
    }

    // Without the role of the screen, nothing is read nor written
    public function testTheRoleOfTheScreenIsAsked(): void
    {
        $guard = $this->createStub(McpGuard::class);
        $guard->method('role')->willThrowException(new ToolCallException('refused'));

        $this->expectException(ToolCallException::class);
        $this->provider($guard)->list();
    }

    private function provider(?McpGuard $guard = null): NewsMcpProvider
    {
        return new NewsMcpProvider($this->entityManager, new NewsFinder($this->entityManager), $guard ?? $this->createStub(McpGuard::class));
    }
}
