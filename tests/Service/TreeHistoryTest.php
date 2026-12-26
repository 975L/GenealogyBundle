<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use c975L\GenealogyBundle\Twig\HistoryExtension;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The history of a person read day after day with that of their unions and documents, the day people joined the tree, and the values told in words
#[RequiresPhpExtension('pdo_sqlite')]
class TreeHistoryTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    private function history(): TreeHistory
    {
        return new TreeHistory($this->entityManager, new TagAwareAdapter(new ArrayAdapter()));
    }

    private function person(string $xref): Person
    {
        return TestEntityManager::person($this->entityManager, $xref);
    }

    // The uid of the person or union holding this id in the demo tree, the id itself for a document or someone gone
    private function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }

    // The ids in the genealogy software of the people these uids name
    /**
     * @param list<string> $uids
     *
     * @return list<string>
     */
    private function xrefs(array $uids): array
    {
        return array_map(fn (string $uid): string => (string) TestEntityManager::xrefOf($this->entityManager, $uid), $uids);
    }

    private function entry(string $xref, string $kind, string $day, bool $exact = true, HistoryAction $action = HistoryAction::Changed): HistoryEntry
    {
        $entry = new HistoryEntry($this->uid($xref), $kind, null, $action, ['before'], ['after'], new \DateTimeImmutable($day), $exact);
        $this->entityManager->persist($entry);

        return $entry;
    }

    public function testTheHistoryOfAPersonDayAfterDay(): void
    {
        $person = $this->person('I8');
        $media = new Media('O1')->setPath('item-1.jpg');
        $this->entityManager->persist($media);
        $person->replaceMedia([$media]);
        $this->entry('O1', HistoryEntry::TRANSCRIPTION, '2026-02-01');
        $this->entry('I8', 'name', '2026-02-01', false);
        // The history of somebody else, and of a document of somebody else
        $this->entry('I9', 'name', '2026-03-01');
        $this->entry('O2', HistoryEntry::TRANSCRIPTION, '2026-03-01');
        $this->entityManager->flush();

        // A day known exactly and one known as an upper bound told under their date alone
        $days = $this->history()->of($person);
        $this->assertSame(['2026-02-01', '2025-06-07', '2024-05-18'], array_map(static fn (array $day): string => $day['day']->format('Y-m-d'), $days));
        $this->assertSame(['O1', 'I8'], $this->xrefs(array_map(static fn (HistoryEntry $entry): string => $entry->getUid(), $days[0]['entries'])));
        // The union of the person with its wedding, then the person with their life
        $this->assertSame(['FAM', 'MARR'], array_map(static fn (HistoryEntry $entry): ?string => $entry->getDetail(), $days[1]['entries']));
        $this->assertSame(['INDI', 'BIRT', 'OCCU', 'DEAT'], array_map(static fn (HistoryEntry $entry): ?string => $entry->getDetail(), $days[2]['entries']));
        // The documents of these days by their id, one no longer in the tree left out
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::MEDIA, 'O9', HistoryAction::Added, null, ['Item 9'], new \DateTimeImmutable('2026-02-01')));
        $this->entityManager->flush();
        $this->assertSame(['O1' => 'item-1.jpg'], $this->history()->documents($this->history()->of($person)));
        $this->assertSame([], $this->history()->documents([]));
    }

    // The scan and the PDF of one act, added to the person and to their union, told once a day; two events with the same value but of another kind each told
    public function testALineReadTwiceTheSameDayToldOnce(): void
    {
        $person = $this->person('I8');
        foreach (['I8' => 'O1', 'F3' => 'O2'] as $xref => $media) {
            $this->entityManager->persist(new HistoryEntry($this->uid($xref), HistoryEntry::MEDIA, $media, HistoryAction::Added, null, ['Item 1'], new \DateTimeImmutable('2026-02-01')));
            $this->entityManager->persist(new HistoryEntry($this->uid($xref), HistoryEntry::MEDIA, 'O3', HistoryAction::Added, null, ['Item 3'], new \DateTimeImmutable('2026-02-01')));
        }
        foreach (['RESI', 'OCCU'] as $tag) {
            $this->entityManager->persist(new HistoryEntry($this->uid('I8'), 'event', $tag, HistoryAction::Added, null, ['', '1851', 'Town', ''], new \DateTimeImmutable('2026-02-01')));
        }
        $this->entityManager->flush();

        $entries = $this->history()->of($person)[0]['entries'];
        $this->assertSame(['O1', 'O3', 'RESI', 'OCCU'], array_map(static fn (HistoryEntry $entry): ?string => $entry->getDetail(), $entries));
    }

    // What joins several people is there once the last of them is, someone back in the tree being so since their return
    public function testTheDayPeopleJoinedTheTree(): void
    {
        $this->entry('I2', HistoryEntry::RECORD, '2026-02-01', true, HistoryAction::Removed);
        $this->entry('I3', HistoryEntry::RECORD, '2026-02-01', true, HistoryAction::Added);
        $this->entry('I998', HistoryEntry::RECORD, '2026-02-01', false, HistoryAction::Added);
        $this->entityManager->flush();
        $history = $this->history();

        $this->assertSame('2024-01-14', $history->arrival([$this->person('I1')]));
        $this->assertSame('2024-05-18', $history->arrival([$this->person('I1'), $this->person('I8'), null]));
        $this->assertSame('2024-01-14', $history->arrival([$this->person('I2')]));
        $this->assertSame('2026-02-01', $history->arrival([$this->person('I3')]));
        $this->assertNull($history->arrival([new Person('I999')]));
        $this->assertNull($history->arrival([new Person('I998')]));
        $this->assertNull($history->arrival([]));
    }

    // The whole tree day after day: the people added and removed by the name written, the sheets changed by their own or their union's details, the documents added counted once
    public function testTheHistoryOfTheWholeTree(): void
    {
        $this->entry('I3', HistoryEntry::RECORD, '2030-01-01', true, HistoryAction::Added);
        $this->entry('I998', HistoryEntry::RECORD, '2030-01-01', true, HistoryAction::Removed);
        $this->entry('I3', 'name', '2030-01-01');
        $this->entry('I8', 'name', '2030-01-01');
        $this->entry('F1', HistoryEntry::EVENT, '2030-01-01');
        $this->entityManager->persist(new HistoryEntry($this->uid('I9'), HistoryEntry::MEDIA, 'O5', HistoryAction::Added, null, ['item-1'], new \DateTimeImmutable('2030-01-01')));
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::MEDIA, 'O5', HistoryAction::Added, null, ['item-1'], new \DateTimeImmutable('2030-01-01')));
        $this->entry('I8', 'name', '2030-01-01', false);
        // A media record arriving is no person, a day bringing nothing else told by none
        $this->entityManager->persist(new HistoryEntry('O5', HistoryEntry::RECORD, 'OBJE', HistoryAction::Added, null, ['item-1'], new \DateTimeImmutable('2030-01-01')));
        $this->entityManager->persist(new HistoryEntry('O6', HistoryEntry::RECORD, 'OBJE', HistoryAction::Added, null, ['item-2'], new \DateTimeImmutable('2031-01-01')));
        $this->entityManager->flush();

        // Read as columns, no entry kept as an entity
        $this->entityManager->clear();
        $days = $this->history()->days(2);
        $this->assertArrayNotHasKey(HistoryEntry::class, $this->entityManager->getUnitOfWork()->getIdentityMap());
        $this->assertCount(2, $days);
        $this->assertSame(['2030-01-01', true], [$days[0]['day']->format('Y-m-d'), $days[0]['exact']]);
        $this->assertSame([$this->uid('I3') => 'after'], $days[0]['added']);
        $this->assertSame([$this->uid('I3')], $days[0]['present']);
        $this->assertSame(['I998' => 'before'], $days[0]['removed']);
        $this->assertEqualsCanonicalizing(['I6', 'I7', 'I8', 'I9'], $this->xrefs(array_keys($days[0]['changed'])));
        $this->assertSame($this->person('I8')->getFullName(), $days[0]['changed'][$this->uid('I8')]);
        $this->assertSame(1, $days[0]['media']);
        $this->assertSame(['2030-01-01', false], [$days[1]['day']->format('Y-m-d'), $days[1]['exact']]);
        $this->assertNotEmpty($this->history()->days());
    }

    // The people an import added or changed after the last entry noted before it: a union for both spouses, those removed and a transcription alone left out
    public function testThePeopleChangedAfterAnEntry(): void
    {
        $before = $this->history()->lastEntry();
        $this->entry('I4', 'name', '2030-01-01');
        $this->entityManager->flush();
        $mark = $this->history()->lastEntry();
        $this->assertGreaterThan($before, $mark);

        $this->entry('I3', HistoryEntry::RECORD, '2030-01-02', true, HistoryAction::Added);
        $this->entry('I8', 'name', '2030-01-02');
        $this->entry('F1', HistoryEntry::EVENT, '2030-01-02');
        $this->entry('I998', HistoryEntry::RECORD, '2030-01-02', true, HistoryAction::Removed);
        $this->entry('I5', HistoryEntry::TRANSCRIPTION, '2030-01-02');
        $this->entityManager->flush();

        $this->assertEqualsCanonicalizing(['I3', 'I6', 'I7', 'I8'], $this->xrefs($this->history()->changedAfter($mark)));
        $this->assertSame([], $this->history()->changedAfter($this->history()->lastEntry()));
    }

    // A document taken off a person or a union tells of nobody, one added does, and so does another change of someone who lost one; the days of the history still tell of them all
    public function testADocumentTakenOffTellsOfNobody(): void
    {
        $this->entry('I4', 'name', '2030-01-01');
        $this->entityManager->flush();
        $mark = $this->history()->lastEntry();

        $this->entry('I3', HistoryEntry::MEDIA, '2030-01-02', true, HistoryAction::Removed);
        $this->entry('F1', HistoryEntry::MEDIA, '2030-01-02', true, HistoryAction::Removed);
        $this->entityManager->flush();
        $this->assertSame([], $this->history()->changedAfter($mark));

        $this->entry('I8', HistoryEntry::MEDIA, '2030-01-02', true, HistoryAction::Added);
        $this->entry('I9', HistoryEntry::MEDIA, '2030-01-02', true, HistoryAction::Removed);
        $this->entry('I9', 'name', '2030-01-02');
        $this->entityManager->flush();
        $this->assertEqualsCanonicalizing(['I8', 'I9'], $this->xrefs($this->history()->changedAfter($mark)));
        $this->assertEqualsCanonicalizing(['I3', 'I6', 'I7', 'I8', 'I9'], $this->xrefs(array_keys($this->history()->days(1)[0]['changed'])));
    }

    // The unions told before the days read change no sheet of them, and a person named by neither part of their name is written "?"
    public function testTheUnionsAndNamesOfTheDaysRead(): void
    {
        $this->entry('F1', HistoryEntry::EVENT, '2029-01-01');
        $this->entry('I8', 'name', '2030-01-01');
        $this->entityManager->flush();

        $days = $this->history()->days(1);
        $this->assertSame(['I8'], $this->xrefs(array_keys($days[0]['changed'])));
        $this->assertEqualsCanonicalizing(['I6', 'I7'], $this->xrefs(array_keys($this->history()->days(2)[1]['changed'])));
        $this->assertSame('?', Person::writtenName('', ''));
        $this->assertSame('Item MARTIN', Person::writtenName('Item', 'Martin'));
    }

    public function testTheValuesInWords(): void
    {
        $extension = new HistoryExtension($this->history(), new GenealogyExtension(TestTwig::translator()), new EventActs($this->entityManager, TestTwig::urlGenerator()));
        $event = new HistoryEntry($this->uid('I1'), HistoryEntry::EVENT, 'BIRT', HistoryAction::Added, null, [], new \DateTimeImmutable());
        $source = new HistoryEntry($this->uid('I1'), HistoryEntry::SOURCE, 'S1', HistoryAction::Added, null, [], new \DateTimeImmutable());

        $this->assertSame('3 avril 1921 · Town-A', $extension->value(['', '3 APR 1921', 'Town-A', ''], $event));
        $this->assertSame('Baker', $extension->value(['Baker', '', '', ''], $event));
        $this->assertSame('Register · 1921', $extension->value(['Register', '1921'], $source));
        $this->assertSame('', $extension->value(null, $event));
    }
}
