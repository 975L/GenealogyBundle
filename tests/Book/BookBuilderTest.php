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
        $this->assertStringContainsString('Union avec Claire BERNARD', $html);
        $this->assertStringContainsString('Descendants de Louis MARTIN', $html);
        $this->assertStringContainsString('Ascendants de Louis MARTIN', $html);
        $this->assertStringContainsString('Génération 4', $html);
        $this->assertStringContainsString('Jeanne MOREL (1903 – 1988 · I15).', $html);
        $this->assertStringContainsString('Ascendants de Louis MARTIN', $html);
        $this->assertStringNotContainsString('Tous les ancêtres', $html);
        // How far the ancestors fold onto themselves, drawn then counted, the names written without links
        $this->assertStringContainsString('Implexes des ancêtres de Louis MARTIN', $html);
        $this->assertStringContainsString('<img class="genealogy-implexes__curve" src="data:image/svg+xml;base64,', $html);
        preg_match('/data:image\/svg\+xml;base64,([^"]+)"/', $html, $curve);
        $this->assertNotFalse(simplexml_load_string(base64_decode($curve[1] ?? '', true) ?: ''));
        $this->assertStringContainsString('Aucun ancêtre n&#039;occupe plusieurs numéros Sosa.', $html);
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
