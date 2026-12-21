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
use c975L\GenealogyBundle\Mcp\MissingSourceMcpProvider;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The missing sources listed, and the records searched for in vain marked, listed and asked for again, as on the site
#[RequiresPhpExtension('pdo_sqlite')]
class MissingSourceMcpProviderTest extends BookTestCase
{
    use RefusingGuardTrait;

    public function testTheToolsKeepTheirNames(): void
    {
        $this->assertSame(['missing_source_list', 'missing_source_unfound_list', 'missing_source_unfound_mark', 'missing_source_unfound_remove'], array_map(static fn ($tool): string => $tool->name, iterator_to_array($this->provider()->getMcpTools(), false)));
        $this->assertSame('missing_source', $this->provider()->getMcpKey());
    }

    public function testARecordMarkedGivesWayAndIsAskedForAgain(): void
    {
        $provider = $this->provider();
        $list = $provider->list('I8');
        $first = $list['records'][0];
        $this->assertSame([$this->uid('I8'), 'birth'], [$first['uid'], $first['kind']]);
        $this->assertSame(1, $list['generation']);
        $this->assertCount($list['generations'][1], $list['records']);
        $this->assertNull($first['people'][0]['tie']);
        $further = $provider->list('I8', 2);
        $this->assertSame(2, $further['generation']);
        $this->assertNotNull($further['records'][0]['people'][0]['tie']);
        $this->assertSame([], $provider->list('I8', 99)['records']);

        $marked = $provider->mark('I8', 'birth', ' Looked for in item-1 ');
        $this->assertSame([$this->uid('I8'), 'birth', 'Looked for in item-1'], [$marked['uid'], $marked['kind'], $marked['note']]);
        $this->assertSame('Looked again', $provider->mark('I8', 'birth', 'Looked again')['note']);
        $this->assertCount(1, $provider->unfound());
        $this->assertNotContains($this->uid('I8') . ':birth', array_map(static fn (array $record): string => $record['uid'] . ':' . $record['kind'], $this->provider()->list('I8')['records']));

        $this->assertSame(['removed' => true], $provider->remove('I8', 'birth'));
        $this->assertSame([], $provider->unfound());
    }

    public function testAMarriageNamedByAPersonIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->mark('I8', 'marriage');
    }

    public function testSomeoneUnknownIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->list('I999');
    }

    public function testTheRoleIsAsked(): void
    {
        $this->provider($this->refusingGuard())->list('I8');
    }

    private function provider(?McpGuard $guard = null): MissingSourceMcpProvider
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $repository = new UnfoundRecordRepository($registry);
        $translator = TestTwig::translator();

        return new MissingSourceMcpProvider($this->entityManager, new MissingSources($this->entityManager, new TagAwareAdapter(new ArrayAdapter()), $repository, $translator), $repository, $translator, $guard ?? $this->createStub(McpGuard::class));
    }
}
