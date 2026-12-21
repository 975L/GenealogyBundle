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
use c975L\GenealogyBundle\Mcp\FactMcpProvider;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The facts listed, read, added and written as on their screen, the tool names of the site kept
#[RequiresPhpExtension('pdo_sqlite')]
class FactMcpProviderTest extends BookTestCase
{
    public function testTheToolsKeepTheirNames(): void
    {
        $this->assertSame(['fact_list', 'fact_get', 'fact_create', 'fact_edit'], array_map(static fn ($tool): string => $tool->name, iterator_to_array($this->provider()->getMcpTools(), false)));
        $this->assertSame('fact', $this->provider()->getMcpKey());
    }

    public function testAFactIsAddedWrittenAndListed(): void
    {
        $provider = $this->provider();
        $fact = $provider->create('Henri MARTIN', ' item-1 ', '2026-01-31', 'I8');
        $this->assertSame(['id' => 2, 'date' => '2026-01-31', 'person' => 'Henri MARTIN', 'uid' => $this->uid('I8'), 'relationship' => null, 'content' => 'item-1', 'rule' => null, 'hidden' => false], $fact);

        $edited = $provider->edit(2, content: 'item-2', xref: '');
        $this->assertSame('item-2', $edited['content']);
        $this->assertNull($edited['uid']);
        $this->assertSame(2, $provider->list()['total']);
        $this->assertSame('item-2', $provider->get(2)['content']);
    }

    // A hidden fact stays in the editors' list, flagged, and leaves the sheet
    public function testAFactIsHiddenAndShownAgain(): void
    {
        $provider = $this->provider();
        $this->assertTrue($provider->edit(1, hidden: true)['hidden']);
        $this->assertSame(1, $provider->list()['total']);
        $this->assertTrue($provider->list()['items'][0]['hidden']);
        $this->assertSame(0, new FactFinder($this->entityManager)->count());

        $this->assertFalse($provider->edit(1, hidden: false)['hidden']);
        $this->assertSame(1, new FactFinder($this->entityManager)->count());
    }

    public function testAWrongDayIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->create('Henri MARTIN', 'item-1', '2026-02-30');
    }

    // An id nobody has is refused, the one a fact already holds kept even once its person is gone
    public function testAnUnknownPersonIsRefused(): void
    {
        $provider = $this->provider();
        $provider->create('Henri MARTIN', 'item-1', null, 'I8');
        $this->entityManager->getConnection()->executeStatement("UPDATE genealogy_fact SET xref = 'I0042' WHERE id = 2");
        $this->entityManager->clear();
        $this->assertSame('item-2', $provider->edit(2, content: 'item-2', xref: 'I0042')['content']);

        $this->expectException(ToolCallException::class);
        $provider->create('Henri MARTIN', 'item-1', null, '@I0001@');
    }

    public function testAnUnknownFactIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->get(999);
    }

    private function provider(): FactMcpProvider
    {
        return new FactMcpProvider($this->entityManager, new FactFinder($this->entityManager), $this->createStub(McpGuard::class));
    }
}
