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
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Link\PersonLinks;
use c975L\GenealogyBundle\Mcp\PrintMcpProvider;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestChartProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use c975L\GenealogyBundle\Tests\Fixtures\TestLinkProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// The documents of a person given by their addresses, a tree holding the person alone left out, and the whole preparation asked for the next run
#[RequiresPhpExtension('pdo_sqlite')]
class PrintMcpProviderTest extends TestCase
{
    use RefusingGuardTrait;

    private EntityManager $entityManager;

    private PreparationRequest $preparationRequest;

    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-print-' . bin2hex(random_bytes(4));
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), new LockFactory(new InMemoryStore()), new TestFolders());
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    private function provider(?McpGuard $guard = null): PrintMcpProvider
    {
        $catalog = new ChartCatalog(TestTwig::wheelPdf(), TestTwig::treePdf(), $this->entityManager, new TagAwareAdapter(new ArrayAdapter()));

        return new PrintMcpProvider($this->entityManager, $catalog, new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::ancestorImplexesPdf($this->entityManager), TestTwig::coverSheet($this->entityManager), TestTwig::translator(), new TestFolders(['prints' => $this->folder]), [new TestChartProvider($this->folder)]), new PersonLinks([new TestLinkProvider()]), $this->preparationRequest, TestTwig::urlGenerator(), $guard ?? $this->createStub(McpGuard::class));
    }

    public function testTheDocumentsOfAPerson(): void
    {
        $documents = $this->provider()->documents('I3')['documents'];

        $this->assertSame('https://example.test/item_route/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['item_1']);
        $this->assertArrayHasKey('item_2', $documents);
        $this->assertSame('https://example.test/genealogy_cover_sheet/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['cover_sheet']);
        $this->assertSame('https://example.test/genealogy_chart_tree/' . TestEntityManager::uidOf($this->entityManager, 'I3') . '/ascendants', $documents['ascendants']);
        $this->assertSame('https://example.test/genealogy_chart_wheel/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['wheel']);
        $this->assertSame('https://example.test/genealogy_tree/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['tree']);
        $this->assertSame('/item-online/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['item_online']);
        $this->assertSame('https://example.test/genealogy_chart_archive/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['zip']);
        $this->assertArrayNotHasKey('descendants', $documents);
        $this->assertArrayNotHasKey('wheel_a4', $documents);
        // The implexes and the map of the ancestors for someone with a parent only
        $this->assertSame('https://example.test/genealogy_ancestor_implexes/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['implexes']);
        $this->assertSame('https://example.test/genealogy_ancestor_map/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['ancestor_map']);
        $this->assertArrayNotHasKey('implexes', $this->provider()->documents('I11')['documents']);
        $this->assertSame('https://example.test/genealogy_wheel/' . TestEntityManager::uidOf($this->entityManager, 'I3'), $documents['wheel_online']);
        $this->assertArrayNotHasKey('wheel_online', $this->provider()->documents('I11')['documents']);
        $this->assertArrayNotHasKey('ancestor_map', $this->provider()->documents('I11')['documents']);
    }

    // When the PDF already drawn were, by the keys of the documents, none before any is drawn
    public function testWhenThePdfWereDrawn(): void
    {
        $this->assertSame([], $this->provider()->documents('I3')['drawn']);
        $pdf = (string) new TestChartProvider($this->folder)->path('item-1', TestEntityManager::uidOf($this->entityManager, 'I3'), true);
        new Filesystem()->touch($pdf, 1765222200);

        $this->assertSame(['item_1' => date(\DateTimeInterface::ATOM, 1765222200), 'item_2' => date(\DateTimeInterface::ATOM, 1765222200)], $this->provider()->documents('I3')['drawn']);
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
