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
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Source;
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

    public function testTheSheetGivesTheSourcesTheRecordsAndTheirTranscriptions(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $person = $this->person($tree, 'I1');
        $family = $tree->unions($person)[0]['family'];
        $this->entityManager->persist(new Source('S1')->setTitle('Register of births')->setPublication('Archives'));
        $this->entityManager->persist($record = new Media('O1')->setPath('Records/item-1.jpg')->setNote('Transcription of the birth'));
        $this->entityManager->persist($marriage = new Media('O2')->setPath('Records/item-2.jpg'));
        $this->entityManager->persist(new Media('O3')->setPath('Records/item-3.jpg'));
        $this->entityManager->persist($photo = new Media('O4')->setPath('Photos/item-4.jpg')->setTitle('Portrait'));
        $person->replaceMedia([$record, $photo]);
        $person->setCitations([['source' => 'S1', 'page' => 'Page 12', 'note' => 'Note without scan'], ['source' => 'S1', 'page' => 'Page 12', 'note' => 'Second note on the same page'], ['source' => 'S1', 'page' => 'Page 13', 'note' => 'Transcription of the death', 'media' => 'O3']]);
        $family->replaceMedia([$marriage]);
        $family->setCitations([['source' => 'S1', 'page' => 'Page 20', 'note' => 'Transcription of the marriage', 'media' => 'O2']]);
        $this->entityManager->flush();

        $html = (string) $this->builder()->html('I1', $tree);

        // Every citation once, its note written only when no scan gives it
        $this->assertStringContainsString('Register of births, Archives · Page 12', $html);
        $this->assertSame(1, substr_count($html, 'Register of births, Archives · Page 12'));
        $this->assertStringContainsString('Note without scan', $html);
        $this->assertStringContainsString('Second note on the same page', $html);
        $this->assertStringContainsString('Register of births, Archives · Page 20', $html);
        // The records of the person, of their union and those a citation carries, each followed by its transcription, the photos apart
        $this->assertStringContainsString('Actes et transcriptions', $html);
        $this->assertStringContainsString('<h4>item-1.jpg</h4>', $html);
        $this->assertStringContainsString('Transcription of the birth', $html);
        $this->assertStringContainsString('Transcription of the marriage', $html);
        $this->assertStringContainsString('Transcription of the death', $html);
        $this->assertSame(1, substr_count($html, 'Transcription of the death'));
        $this->assertStringContainsString('<figcaption>Portrait</figcaption>', $html);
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
