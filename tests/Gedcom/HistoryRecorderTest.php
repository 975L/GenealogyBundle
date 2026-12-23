<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Tests\Fixtures\SuccessiveImportsTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// What each import adds to the history: the tree as it stands the first time, dated as far as the file tells, then what changed from a file to the next, and nothing when the tree is the same
#[RequiresPhpExtension('pdo_sqlite')]
class HistoryRecorderTest extends TestCase
{
    use SuccessiveImportsTrait;

    // A person with a birth, a photo, a source and a note, their parent's family and a transcribed document
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Anna /Item/
        1 BIRT
        2 DATE 3 MAR 1901
        1 DEAT
        2 DATE 1980
        1 OBJE @O1@
        1 SOUR @S1@
        2 PAGE p. 1
        1 NOTE First note
        1 FAMC @F1@
        1 CHAN
        2 DATE 5 MAY 2024
        0 @I2@ INDI
        1 NAME Paul /Item/
        1 CHAN
        2 DATE 6 JUN 2024
        0 @F1@ FAM
        1 HUSB @I2@
        1 CHIL @I1@
        1 CHAN
        2 DATE 6 JUN 2024
        0 @O1@ OBJE
        1 FILE item-1.jpg
        2 TITL Item 1
        1 NOTE First words
        0 @S1@ SOUR
        1 TITL Register
        0 TRLR

        GED;

    protected function setUp(): void
    {
        $this->startImports();
    }

    // Imports a tree after the former one, and tells the entries it added: record, action, kind, detail, values, day, "~" before a day not known for sure
    /** @return list<string> */
    private function import(string $tree, bool $force = false): array
    {
        $known = array_map(static fn (HistoryEntry $entry): ?int => $entry->getId(), $this->entries());
        $this->importAfter($tree, $force);

        return array_values(array_map($this->told(...), array_filter($this->entries(), static fn (HistoryEntry $entry): bool => !\in_array($entry->getId(), $known, true))));
    }

    /** @return list<HistoryEntry> */
    private function entries(): array
    {
        return $this->entityManager->getRepository(HistoryEntry::class)->findBy([], ['id' => \SortDirection::Ascending]);
    }

    private function told(HistoryEntry $entry): string
    {
        $value = static fn (?array $value): string => implode('/', array_filter($value ?? [], static fn (string $part): bool => '' !== $part));

        return implode(' ', [TestEntityManager::xrefOf($this->entityManager, $entry->getUid()), $entry->getAction()->value, $entry->getKind(), $entry->getDetail() ?? '-', $value($entry->getOldValue()) . '>' . $value($entry->getNewValue()), ($entry->isExact() ? '' : '~') . $entry->getDay()->format('Y-m-d')]);
    }

    private static function today(): string
    {
        return new \DateTimeImmutable('today')->format('Y-m-d');
    }

    // The file telling no creation, everything is there since the last change of its record at the latest
    public function testATreeMetForTheFirstTime(): void
    {
        $this->assertSame([
            'I1 added record INDI >Anna ITEM ~2024-05-05',
            'I1 added event BIRT >3 MAR 1901 ~2024-05-05',
            'I1 added event DEAT >1980 ~2024-05-05',
            'I1 added media O1 >Item 1 ~2024-05-05',
            'I1 added source S1 >Register/p. 1 ~2024-05-05',
            'I2 added record INDI >Paul ITEM ~2024-06-06',
            'F1 added record FAM >Paul ITEM ~2024-06-06',
        ], $this->import(self::TREE));
    }

    // The days the software created things, _CREA or the CREA of GEDCOM 7, nothing of a person being told before they were there, and a day yet to come or cut short left unread
    public function testTheDaysOfCreationOfTheFile(): void
    {
        $tree = str_replace(
            ["1 NAME Anna /Item/\n", "2 DATE 3 MAR 1901\n", "0 @O1@ OBJE\n", "1 NAME Paul /Item/\n", "1 HUSB @I2@\n"],
            ["1 CREA\n2 DATE 1 FEB 2020\n1 NAME Anna /Item/\n", "2 DATE 3 MAR 1901\n2 _CREA\n3 DATE 2 FEB 2021\n", "0 @O1@ OBJE\n1 _CREA\n2 DATE 4 APR 2015\n", "1 NAME Paul /Item/\n1 _CREA\n2 DATE 1 JAN 2999\n", "1 _CREA\n2 DATE FEB 2020\n1 HUSB @I2@\n"],
            self::TREE,
        );

        $this->assertSame([
            'I1 added record INDI >Anna ITEM 2020-02-01',
            'I1 added event BIRT >3 MAR 1901 2021-02-02',
            'I1 added event DEAT >1980 ~2024-05-05',
            'I1 added media O1 >Item 1 2020-02-01',
            'I1 added source S1 >Register/p. 1 ~2024-05-05',
            'I2 added record INDI >Paul ITEM ~2024-06-06',
            'F1 added record FAM >Paul ITEM ~2024-06-06',
        ], $this->import($tree));
    }

    // Everything of a record never changed since its creation came that very day
    public function testARecordNeverChangedSinceItsCreation(): void
    {
        $told = $this->import(str_replace("1 NAME Anna /Item/\n", "1 NAME Anna /Item/\n1 _CREA\n2 DATE 5 MAY 2024\n", self::TREE));

        $this->assertContains('I1 added event DEAT >1980 2024-05-05', $told);
    }

    // The same tree tells nothing: the same file, forced, read by a former version of the importer, or with other days of change alone
    public function testTheSameTreeTellsNothing(): void
    {
        $this->import(self::TREE);

        $this->assertSame([], $this->import(self::TREE));
        $this->assertSame([], $this->import(self::TREE, true));
        $this->entityManager->persist(new ImportLog('former', []));
        $this->entityManager->flush();
        $this->assertSame([], $this->import(self::TREE));
        $this->assertSame([], $this->import(str_replace('5 MAY 2024', '7 JUL 2024', self::TREE)));
    }

    // Each thing corrected is one change, whatever it is
    public function testWhatIsCorrected(): void
    {
        $this->import(self::TREE);
        $told = $this->import(str_replace(['Anna', 'DATE 1980', 'p. 1', 'First note', 'First words', 'Item 1'], ['Hanna', 'DATE 4 APR 1981', 'p. 2', 'Second note', 'Second words', 'Item one'], self::TREE));

        $this->assertSame([
            'I1 changed name - Anna ITEM>Hanna ITEM ' . self::today(),
            'I1 changed event DEAT 1980>4 APR 1981 ' . self::today(),
            'I1 changed source S1 Register/p. 1>Register/p. 2 ' . self::today(),
            'I1 changed note - First note>Second note ' . self::today(),
            'O1 changed transcription - First words>Second words ' . self::today(),
        ], $told);
    }

    // A text the file cuts over several lines is compared and told whole, its "@" written once
    public function testATextOverSeveralLines(): void
    {
        $tree = str_replace(['1 NOTE First note', '1 NOTE First words'], ["1 NOTE First no\n2 CONC te\n2 CONT End a@@b", "1 NOTE First wor\n2 CONC ds\n2 CONT End"], self::TREE);
        $this->import($tree);

        $this->assertSame([
            "I1 changed note - First note\nEnd a@b>First note\nFinish a@b " . self::today(),
            "O1 changed transcription - First words\nEnd>First words\nFinish " . self::today(),
        ], $this->import(str_replace('2 CONT End', '2 CONT Finish', $tree)));
    }

    // The notes of an event and the other names told apart, the event itself unchanged by its note
    public function testEventNotesAndOtherNames(): void
    {
        $this->import(self::TREE);
        $noted = str_replace(["1 NAME Anna /Item/\n", "2 DATE 1980\n"], ["1 NAME Anna /Item/\n1 NAME Annie /Other/\n", "2 DATE 1980\n2 NOTE In her sleep\n"], self::TREE);

        $this->assertSame(['I1 added other_name - >Annie OTHER ' . self::today(), 'I1 added event_note DEAT >In her sleep ' . self::today()], $this->import($noted));
        $this->assertSame(['I1 changed event_note DEAT In her sleep>At home ' . self::today()], $this->import(str_replace('In her sleep', 'At home', $noted)));
    }

    // Among several details of a same group, only the one that differs is told
    public function testOneOfSeveralNamesOrNotesChanging(): void
    {
        $tree = str_replace(["1 NAME Anna /Item/\n", "2 DATE 1980\n"], ["1 NAME Anna /Item/\n1 NAME Annie /Other/\n1 NAME Nan /Third/\n", "2 DATE 1980\n1 RESI\n2 DATE 1950\n2 NOTE By the river\n1 RESI\n2 DATE 1960\n2 NOTE On the hill\n"], self::TREE);
        $this->import($tree);

        $this->assertSame(['I1 removed other_name - Annie OTHER> ' . self::today()], $this->import($tree = str_replace("1 NAME Annie /Other/\n", '', $tree)));
        $this->assertSame(['I1 changed event_note RESI On the hill>Near the hill ' . self::today()], $this->import(str_replace('On the hill', 'Near the hill', $tree)));
    }

    // What joins a record and what leaves it, a second event of a kind leaving the first one alone
    public function testWhatIsAddedAndRemoved(): void
    {
        $this->import(self::TREE);
        $told = $this->import(str_replace(["1 DEAT\n2 DATE 1980\n1 OBJE @O1@\n", "1 FAMC @F1@\n"], ["1 BIRT\n2 DATE 1 JAN 1900\n1 OCCU Baker\n", ''], self::TREE));

        $this->assertSame([
            'I1 removed parents - Paul ITEM> ' . self::today(),
            'I1 added event BIRT >1 JAN 1900 ' . self::today(),
            'I1 removed event DEAT 1980> ' . self::today(),
            'I1 removed media O1 Item 1> ' . self::today(),
            'I1 added event OCCU >Baker ' . self::today(),
        ], $told);
    }

    // Someone new arrives with their events on the day the file tells, unless it comes before the former import, which did not hold them; someone gone is told once
    public function testPeopleComingAndLeaving(): void
    {
        $this->import(self::TREE);
        $log = $this->entityManager->getRepository(ImportLog::class)->findOneBy([]) ?? throw new \LogicException();
        new \ReflectionProperty($log, 'importedAt')->setValue($log, new \DateTimeImmutable('2025-01-10 15:00'));
        $this->entityManager->flush();
        $person = static fn (string $xref, string $day): string => sprintf("0 @%s@ INDI\n1 NAME Zoe /Item/\n1 _CREA\n2 DATE %s\n1 BIRT\n2 DATE 1990\n2 _CREA\n3 DATE %s\n", $xref, $day, $day);
        $tree = str_replace('0 TRLR', $person('I3', '10 JAN 2025') . $person('I4', '1 JAN 2025') . '0 TRLR', self::TREE);

        $this->assertSame([
            'I3 added record INDI >Zoe ITEM 2025-01-10',
            'I3 added event BIRT >1990 2025-01-10',
            'I4 added record INDI >Zoe ITEM ' . self::today(),
            'I4 added event BIRT >1990 ' . self::today(),
        ], $this->import($tree));

        // Someone gone no longer holding their id in the tree, told under their uid
        $gone = [TestEntityManager::uidOf($this->entityManager, 'I3'), TestEntityManager::uidOf($this->entityManager, 'I4')];
        $this->assertSame([$gone[0] . ' removed record INDI Zoe ITEM> ' . self::today(), $gone[1] . ' removed record INDI Zoe ITEM> ' . self::today()], $this->import(self::TREE));
    }

    // The days unknown so far are set once a later file tells them, without any new entry
    public function testTheDaysToldByALaterFile(): void
    {
        $this->import(self::TREE);
        $told = $this->import(str_replace(["1 NAME Anna /Item/\n", "2 DATE 1980\n", "2 PAGE p. 1\n"], ["1 NAME Anna /Item/\n1 _CREA\n2 DATE 1 FEB 2020\n", "2 DATE 1980\n2 _CREA\n3 DATE 2 FEB 2021\n", "2 PAGE p. 1\n2 _CREA\n3 DATE 3 FEB 2022\n"], self::TREE));

        $this->assertSame([], $told);
        $this->assertSame([
            'I1 added record INDI >Anna ITEM 2020-02-01',
            'I1 added event BIRT >3 MAR 1901 ~2024-05-05',
            'I1 added event DEAT >1980 2021-02-02',
            'I1 added media O1 >Item 1 ~2024-05-05',
            'I1 added source S1 >Register/p. 1 2022-02-03',
        ], \array_slice(array_map($this->told(...), $this->entries()), 0, 5));
    }

    // A record told created earlier than the day it arrived, two records merged into the later one, moved back to that day with what came with it; a later creation changing nothing
    public function testAnArrivalMovedBack(): void
    {
        $this->import(str_replace(["1 NAME Anna /Item/\n", "2 DATE 1980\n"], ["1 NAME Anna /Item/\n1 _CREA\n2 DATE 1 FEB 2024\n", "2 DATE 1980\n2 _CREA\n3 DATE 2 FEB 2019\n"], self::TREE));
        $told = $this->import(str_replace(["1 NAME Anna /Item/\n", "2 DATE 1980\n"], ["1 NAME Anna /Item/\n1 _CREA\n2 DATE 1 FEB 2020\n", "2 DATE 1980\n2 _CREA\n3 DATE 2 FEB 2019\n"], self::TREE));

        $this->assertSame([], $told);
        $this->assertSame('I1 added record INDI >Anna ITEM 2020-02-01', $this->told($this->entries()[0]));
        $this->assertContains('I1 added event DEAT >1980 2020-02-01', array_map($this->told(...), $this->entries()));

        $this->import(str_replace("1 NAME Anna /Item/\n", "1 NAME Anna /Item/\n1 _CREA\n2 DATE 1 MAR 2020\n", self::TREE));
        $this->assertSame('I1 added record INDI >Anna ITEM 2020-02-01', $this->told($this->entries()[0]));
    }

    // A site updated with its tree already imported: the same file is read once more to start the history, and the former file gone starts it anew without comparing
    public function testAHistoryStartedAfterTheTree(): void
    {
        $this->import(self::TREE);
        $this->entityManager->createQuery('DELETE FROM ' . HistoryEntry::class)->execute();

        $this->assertCount(7, $this->import(self::TREE));
        $this->former = $this->folder . '/gone.ged';
        $this->assertSame([], $this->import(str_replace('Anna', 'Hanna', self::TREE)));
    }
}
