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
use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Mcp\PrintMcpProvider;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The documents of a person given by their addresses, a tree holding the person alone left out, and the whole preparation asked for the next run
#[RequiresPhpExtension('pdo_sqlite')]
class PrintMcpProviderTest extends TestCase
{
    use RefusingGuardTrait;

    private EntityManager $entityManager;

    private PreparationRequest $preparationRequest;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
    }

    private function provider(?McpGuard $guard = null): PrintMcpProvider
    {
        $catalog = new ChartCatalog(TestTwig::wheelPdf(), TestTwig::treePdf(), $this->entityManager, new TagAwareAdapter(new ArrayAdapter()));

        return new PrintMcpProvider($this->entityManager, $catalog, $this->preparationRequest, TestTwig::urlGenerator(), $guard ?? $this->createStub(McpGuard::class));
    }

    public function testTheDocumentsOfAPerson(): void
    {
        $documents = $this->provider()->documents('I3')['documents'];

        $this->assertSame('https://example.test/genealogy_book/I3', $documents['book']);
        $this->assertSame('https://example.test/genealogy_chart_tree/I3/ascendants', $documents['ascendants']);
        $this->assertSame('https://example.test/genealogy_chart_wheel/I3', $documents['wheel']);
        $this->assertSame('https://example.test/genealogy_tree/I3', $documents['tree']);
        $this->assertSame('https://example.test/genealogy_chart_archive/I3', $documents['zip']);
        $this->assertArrayNotHasKey('descendants', $documents);
        $this->assertArrayNotHasKey('wheel_a4', $documents);
    }

    public function testSomeoneUnknownHasNoDocuments(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->documents('I999');
    }

    public function testThePreparationIsAskedForTheNextRun(): void
    {
        $this->assertSame(['asked' => true, 'running' => false], $this->provider()->prepare());
        $this->assertTrue($this->preparationRequest->isAsked());
    }

    public function testOnlyAnAdministratorAsksThePreparation(): void
    {
        $this->provider($this->refusingGuard())->prepare();
    }
}
