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
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Mcp\TreeCheckMcpProvider;
use c975L\GenealogyBundle\Service\DateChecks;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\SuccessiveImportsTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The people who may be one listed and answered, and the dates that cannot be listed, as on the back office
#[RequiresPhpExtension('pdo_sqlite')]
class TreeCheckMcpProviderTest extends TestCase
{
    use RefusingGuardTrait;
    use SuccessiveImportsTrait;

    // Two Item namesakes, one dead before being born
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Paul /Item/
        1 BIRT
        2 DATE 1900
        1 DEAT
        2 DATE 1890
        0 @I2@ INDI
        1 NAME Paul /Item/
        0 TRLR

        GED;

    protected function setUp(): void
    {
        $this->startImports();
        $this->importAfter(self::TREE);
    }

    public function testTheToolsKeepTheirNames(): void
    {
        $this->assertSame(['genealogy_duplicate_list', 'genealogy_duplicate_resolve', 'genealogy_date_issues'], array_map(static fn ($tool): string => $tool->name, iterator_to_array($this->provider()->getMcpTools(), false)));
        $this->assertSame('tree_check', $this->provider()->getMcpKey());
    }

    public function testAPairIsListedAndAnsweredOnce(): void
    {
        $provider = $this->provider();
        $pairs = $provider->list();
        $this->assertCount(1, $pairs);
        $this->assertNull($pairs[0]['answer']);
        $this->assertEqualsCanonicalizing(['I1', 'I2'], array_column($pairs[0]['people'], 'xref'));

        $this->assertSame(['id' => $pairs[0]['id'], 'answer' => 'different'], $provider->resolve($pairs[0]['id'], 'different'));
        $this->assertSame([], $provider->list());

        $this->expectException(ToolCallException::class);
        $provider->resolve($pairs[0]['id'], 'same');
    }

    public function testTheDatesThatCannotBeAreTold(): void
    {
        $issues = $this->provider()->dateIssues();

        $this->assertSame([['I1', 'death_before_birth', 'décès avant la naissance', null]], array_map(static fn (array $issue): array => [$issue['person']['xref'], $issue['issue'], $issue['text'], $issue['other']], $issues));
    }

    public function testTheRoleIsAsked(): void
    {
        $this->provider($this->refusingGuard())->list();
    }

    private function provider(?McpGuard $guard = null): TreeCheckMcpProvider
    {
        return new TreeCheckMcpProvider(new Duplicates($this->entityManager), new DateChecks($this->entityManager), TestTwig::translator(), $guard ?? $this->createStub(McpGuard::class));
    }
}
