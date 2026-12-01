<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\FamilyTree;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The book rendered for real on the demo tree: cover, sheet, both accounts and the list of ancestors
#[RequiresPhpExtension('pdo_sqlite')]
class BookBuilderTest extends BookTestCase
{
    public function testTheBookOfAPerson(): void
    {
        $html = (string) $this->builder()->html('I1', FamilyTree::load($this->entityManager));

        $this->assertStringContainsString('Ma généalogie', $html);
        $this->assertStringContainsString('Fiche individuelle', $html);
        $this->assertStringContainsString('Union avec BERNARD Claire', $html);
        $this->assertStringContainsString('Descendants de MARTIN Louis', $html);
        $this->assertStringContainsString('Ascendants de MARTIN Louis', $html);
        $this->assertStringContainsString('Génération 4', $html);
        $this->assertStringContainsString('13. MOREL Jeanne.', $html);
        $this->assertStringContainsString('Tous les ancêtres', $html);
    }

    // The sheet printed alone: the person, their parents and unions, without the cover nor the descendants and ancestors
    public function testTheSheetAlone(): void
    {
        $html = (string) $this->builder()->sheet('I1', FamilyTree::load($this->entityManager));

        $this->assertStringContainsString('Fiche individuelle', $html);
        $this->assertStringContainsString('Union avec BERNARD Claire', $html);
        $this->assertStringNotContainsString('Ma généalogie', $html);
        $this->assertStringNotContainsString('Descendants de MARTIN Louis', $html);
        $this->assertStringNotContainsString('Tous les ancêtres', $html);
        $this->assertNull($this->builder()->sheet('I999', FamilyTree::load($this->entityManager)));
    }

    public function testTheSameTreeGivesTheSameHtml(): void
    {
        $first = $this->builder()->html('I1', FamilyTree::load($this->entityManager));
        $this->entityManager->clear();

        $this->assertSame($first, $this->builder()->html('I1', FamilyTree::load($this->entityManager)));
    }

    public function testNoBookForSomeoneUnknown(): void
    {
        $this->assertNull($this->builder()->html('I999', FamilyTree::load($this->entityManager)));
    }
}
