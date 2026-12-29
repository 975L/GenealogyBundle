<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The transcriptions the genealogy software holds: the note of a media first, else the note of a citation carrying it, shared by the files of one record
#[RequiresPhpExtension('pdo_sqlite')]
class TranscriptionIndexTest extends BookTestCase
{
    public function testTheNoteOfAMediaThenOfACitation(): void
    {
        foreach ([new Media('O1')->setPath('Records/item-1.jpg')->setNote(' Noted on the media '), new Media('O2')->setPath('Records/item-2.jpg'), new Media('O3')->setPath('Records/item-2.pdf'), new Media('O4')->setPath('Records/item-3.jpg'), new Media('O5')->setPath('')->setNote('Noted without file')] as $media) {
            $this->entityManager->persist($media);
        }
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setCitations([['source' => 'S1', 'page' => null, 'note' => 'Cited beside', 'media' => 'O1'], ['source' => 'S1', 'page' => null, 'note' => 'Cited on a person', 'media' => 'O2']]);
        $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->setCitations([['source' => 'S1', 'page' => null, 'note' => null, 'media' => 'O4']]);
        $this->entityManager->flush();
        $index = new TranscriptionIndex($this->entityManager);

        $this->assertSame('Noted on the media', $index->of('Records/item-1'));
        $this->assertSame('Cited on a person', $index->of('Records/item-2'));
        $this->assertNull($index->of('Records/item-3'));
        // A media without file is never kept under the path of another
        $this->assertNull($index->of(TranscriptionIndex::base('')));
        $this->assertSame('Records/item-2', TranscriptionIndex::base('Records/item-2.pdf'));
        $this->assertSame('item-4', TranscriptionIndex::base('item-4.jpg'));
    }

    // A record shared by two people, each with a scan of their own under one citation: its note goes to both, unless a scan has a citation of its own
    public function testTheNoteOfACitationCarryingSeveralMedia(): void
    {
        foreach (['O1', 'O2', 'O3'] as $rank => $xref) {
            $this->entityManager->persist(new Media($xref)->setPath('Records/item-' . ($rank + 1) . '.jpg'));
        }
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setCitations([['source' => 'S1', 'page' => 'Act 1', 'note' => 'Shared record', 'media' => 'O1', 'otherMedia' => ['O2', 'O3']]]);
        $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->setCitations([['source' => 'S1', 'page' => 'Act 3', 'note' => 'Own record', 'media' => 'O3']]);
        $this->entityManager->flush();
        $index = new TranscriptionIndex($this->entityManager);

        $this->assertSame('Shared record', $index->of('Records/item-1'));
        $this->assertSame('Shared record', $index->of('Records/item-2'));
        $this->assertSame('Act 1', $index->citationOf('Records/item-2')['citation']['page'] ?? null);
        $this->assertSame('Own record', $index->of('Records/item-3'));
        $this->assertSame('Act 3', $index->citationOf('Records/item-3')['citation']['page'] ?? null);
    }

    // A second scan also tied to its event by its name, with no source: the reference of the shared citation is given, not that one
    public function testTheSourcedCitationIsPreferred(): void
    {
        foreach (['O1' => 'item-1', 'O2' => 'item-2', 'O3' => 'item-3'] as $xref => $name) {
            $this->entityManager->persist(new Media($xref)->setPath('Records/' . $name . '.jpg'));
        }
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setCitations([
            ['source' => '', 'page' => 'Birth record', 'note' => null, 'media' => 'O2'],
            ['source' => '', 'page' => 'Death record', 'note' => null, 'media' => 'O3'],
            ['source' => 'S1', 'page' => 'Act 1', 'note' => 'Shared record', 'media' => 'O1', 'otherMedia' => ['O2']],
        ]);
        $this->entityManager->flush();
        $index = new TranscriptionIndex($this->entityManager);

        $this->assertSame('Act 1', $index->citationOf('Records/item-2')['citation']['page'] ?? null);
        $this->assertSame('Shared record', $index->of('Records/item-2'));
        $this->assertSame('Death record', $index->citationOf('Records/item-3')['citation']['page'] ?? null);
    }

    // The citation carrying the media of a record, with its source, for the page of the act to hold its whole reference
    public function testTheCitationOfARecord(): void
    {
        $this->entityManager->persist(new Media('O1')->setPath('Records/item-1.jpg'));
        $this->entityManager->persist(new Source('S1')->setTitle('Parish register'));
        $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->setCitations([['source' => 'S1', 'page' => 'Act 9, view 12', 'note' => null, 'media' => 'O1']]);
        $this->entityManager->flush();
        $cited = new TranscriptionIndex($this->entityManager)->citationOf('Records/item-1');

        $this->assertSame('Act 9, view 12', $cited['citation']['page'] ?? null);
        $this->assertSame('Parish register', $cited['source']?->getTitle());
        $this->assertNull(new TranscriptionIndex($this->entityManager)->citationOf('Records/item-2'));
    }
}
