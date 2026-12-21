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
use c975L\GenealogyBundle\Mcp\HistoryMcpProvider;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The history of a person as an agent reads it, by the accounts that may read the tree alone
#[RequiresPhpExtension('pdo_sqlite')]
class HistoryMcpProviderTest extends TestCase
{
    use RefusingGuardTrait;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    private function provider(?McpGuard $guard = null): HistoryMcpProvider
    {
        return new HistoryMcpProvider($this->entityManager, new TreeHistory($this->entityManager, new TagAwareAdapter(new ArrayAdapter())), $guard ?? $this->createStub(McpGuard::class));
    }

    public function testTheHistoryOfAPerson(): void
    {
        $days = $this->provider()->historyOf('I8');

        $this->assertSame(['2025-06-07', '2024-05-18'], array_column($days, 'day'));
        $this->assertTrue($days[0]['exact']);
        $this->assertSame(['record' => TestEntityManager::uidOf($this->entityManager, 'I8'), 'action' => 'added', 'kind' => 'record', 'detail' => 'INDI', 'before' => null, 'after' => ['Henri MARTIN']], $days[1]['entries'][0]);
        $this->assertSame(['genealogy_history', 'genealogy_history_days'], array_column(iterator_to_array($this->provider()->getMcpTools(), false), 'name'));
    }

    // The whole tree day after day, the days asked at most
    public function testTheHistoryOfTheTree(): void
    {
        $days = $this->provider()->days(1);

        $this->assertCount(1, $days);
        $this->assertSame(['day', 'exact', 'added', 'present', 'removed', 'changed', 'media'], array_keys($days[0]));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $days[0]['day']);
    }

    public function testSomeoneUnknownHasNoHistory(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->historyOf('I999');
    }

    public function testAnAccountThatMayNotReadTheTreeIsRefused(): void
    {
        $this->provider($this->refusingGuard())->historyOf('I8');
    }
}
