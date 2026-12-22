<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Templates;

use c975L\GenealogyBundle\Entity\Duplicate;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The back office's checks of the tree rendered for real, with the EasyAdmin layout reduced to its blocks
#[RequiresPhpExtension('pdo_sqlite')]
class TreeChecksTemplateTest extends TestCase
{
    public function testAPairToAnswerAPairToMergeAndADateIssue(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        $twig = TestTwig::create(null, $entityManager);
        $person = TestEntityManager::person($entityManager, 'I1');
        $other = TestEntityManager::person($entityManager, 'I2');
        $foundAt = new \DateTimeImmutable('2026-01-31');

        $html = $twig->render('@c975LGenealogy/management/tree_checks.html.twig', [
            'duplicates' => [
                ['id' => 7, 'foundAt' => $foundAt, 'answer' => null, 'person' => $person, 'other' => $other],
                ['id' => 8, 'foundAt' => $foundAt, 'answer' => Duplicate::SAME, 'person' => $other, 'other' => $person],
            ],
            'dateIssues' => [['person' => $person, 'issue' => 'death_before_birth', 'parameters' => [], 'other' => $other]],
        ]);

        $this->assertStringContainsString('id="genealogy-duplicates"', $html);
        $this->assertStringContainsString('id="genealogy-date-issues"', $html);
        $this->assertSame(1, substr_count($html, '<form method="post" action="/management_genealogy_duplicate/7"'));
        $this->assertStringNotContainsString('/management_genealogy_duplicate/8', $html);
        $this->assertStringContainsString('value="token-genealogy_duplicate"', $html);
        $this->assertStringContainsString('href="/genealogy_person/' . $person->getUid() . '"', $html);
        $this->assertStringNotContainsString('label.genealogy_', $html);
        $this->assertStringNotContainsString('chart.reliability_issue_', $html);
    }

    public function testNothingToCheck(): void
    {
        $twig = TestTwig::create();

        $html = $twig->render('@c975LGenealogy/management/tree_checks.html.twig', ['duplicates' => [], 'dateIssues' => []]);

        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('label.genealogy_', $html);
    }
}
