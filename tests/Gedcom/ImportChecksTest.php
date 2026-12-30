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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Gedcom\ImportChecks;
use c975L\GenealogyBundle\Gedcom\RecordMatcher;
use c975L\GenealogyBundle\Service\PersonReportTargetProvider;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Tests\Fixtures\SuccessiveImportsTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The pairs an import made with doubt, answered: the same person given back their uid and what held it, or two people parted
#[RequiresPhpExtension('pdo_sqlite')]
class ImportChecksTest extends TestCase
{
    use SuccessiveImportsTrait;

    // A daughter and her father
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Anna /Item/
        1 BIRT
        2 DATE 3 MAR 1901
        1 FAMC @F1@
        0 @I2@ INDI
        1 NAME Paul /Item/
        0 @F1@ FAM
        1 HUSB @I2@
        1 CHIL @I1@
        0 TRLR

        GED;

    // The daughter renumbered and her given name corrected: one removed beside one created, alike
    private const string RENAMED = <<<'GED'
        0 HEAD
        0 @I3@ INDI
        1 NAME Anne /Item/
        1 BIRT
        2 DATE 3 MAR 1901
        1 FAMC @F1@
        0 @I2@ INDI
        1 NAME Paul /Item/
        0 @F1@ FAM
        1 HUSB @I2@
        1 CHIL @I3@
        0 TRLR

        GED;

    // Someone else under the daughter's id: kept on the id alone
    private const string OTHER = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Bertha /Other/
        1 BIRT
        2 DATE 1950
        0 @I2@ INDI
        1 NAME Paul /Item/
        0 TRLR

        GED;

    private ImportChecks $importChecks;

    protected function setUp(): void
    {
        $this->startImports();
        $this->importChecks = new ImportChecks($this->entityManager, new TreeCacheInvalidator(new TagAwareAdapter(new ArrayAdapter())), TestEntityManager::uidBackfill($this->entityManager));
    }

    // The daughter marked as searched for in vain, her uid given back
    private function markUnfound(): string
    {
        $uid = TestEntityManager::uidOf($this->entityManager, 'I1');
        $this->entityManager->persist(new UnfoundRecord($uid, 'birth', 'Anna ITEM'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $uid;
    }

    // The coming and going of people the history tells, as uid and action
    /** @return list<string> */
    private function records(): array
    {
        $entries = $this->entityManager->getRepository(HistoryEntry::class)->findBy(['kind' => HistoryEntry::RECORD, 'detail' => 'INDI'], ['id' => \SortDirection::Ascending]);

        return array_map(static fn (HistoryEntry $entry): string => $entry->getUid() . ' ' . $entry->getAction()->value, $entries);
    }

    private function lastLog(): ImportLog
    {
        return $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending]) ?? throw new \LogicException('No import.');
    }

    // The person corrected is told to check, and answered as the same one gets back the uid and what was tied to it, the import no longer telling one gone and one come
    public function testTheSamePersonGetsBackTheirUid(): void
    {
        $this->importAfter(self::TREE);
        $former = $this->markUnfound();
        $this->importAfter(self::RENAMED);
        $created = TestEntityManager::uidOf($this->entityManager, 'I3');
        // A report made on the sheet of the person created follows them
        TestEntityManager::withSiteTables($this->entityManager);
        $this->entityManager->getConnection()->executeStatement('INSERT INTO site_report (id, ownerType, ownerKey) VALUES (1, ?, ?)', [PersonReportTargetProvider::TYPE, $created]);

        $open = $this->importChecks->open();
        $this->assertCount(1, $open);
        $this->assertSame([RecordMatcher::REPLACED, $created, $former, 'I3', 'I1', 'Anne ITEM', 'Anna ITEM'], [$open[0]['kind'], $open[0]['uid'], $open[0]['formerUid'], $open[0]['xref'], $open[0]['formerXref'], $open[0]['name'], $open[0]['formerName']]);
        $this->assertContains($former . ' removed', $this->records());
        $this->assertContains($created . ' added', $this->records());

        $this->importChecks->resolve($open[0]['log'], $open[0]['index'], ImportChecks::SAME);
        $this->entityManager->clear();

        $this->assertSame($former, TestEntityManager::uidOf($this->entityManager, 'I3'));
        // The id on their papers comes back with it
        $this->assertSame('I1', TestEntityManager::person($this->entityManager, 'I3')->getReference());
        $this->assertSame([$former . ' added', TestEntityManager::uidOf($this->entityManager, 'I2') . ' added'], $this->records());
        $this->assertSame(1, $this->entityManager->getRepository(UnfoundRecord::class)->count(['uid' => $former]));
        $this->assertSame([], $this->importChecks->open());
        $this->assertSame(ImportChecks::SAME, $this->lastLog()->getChecks()[0]['answer']);
        $this->assertSame($former, $this->entityManager->getConnection()->fetchOne('SELECT ownerKey FROM site_report'));
    }

    // Someone else kept on the id alone, answered as two people, takes a uid of their own: the former one stays with what was tied to it, told gone
    public function testTwoPeoplePartTheirUid(): void
    {
        $this->importAfter(self::TREE);
        $former = $this->markUnfound();
        $this->importAfter(self::OTHER);

        $open = $this->importChecks->open();
        $this->assertCount(1, $open);
        $this->assertSame([RecordMatcher::KEPT, $former, 'Bertha OTHER', 'Anna ITEM'], [$open[0]['kind'], $open[0]['uid'], $open[0]['name'], $open[0]['formerName']]);

        $this->importChecks->resolve($open[0]['log'], $open[0]['index'], ImportChecks::DIFFERENT);
        $this->entityManager->clear();

        $uid = TestEntityManager::uidOf($this->entityManager, 'I1');
        $this->assertNotSame($former, $uid);
        $this->assertTrue(Person::isUid($uid));
        $this->assertSame([$former . ' added', TestEntityManager::uidOf($this->entityManager, 'I2') . ' added', $former . ' removed', $uid . ' added'], $this->records());
        $this->assertSame(1, $this->entityManager->getRepository(UnfoundRecord::class)->count(['uid' => $former]));
        $this->assertSame(0, $this->entityManager->getRepository(UnfoundRecord::class)->count(['uid' => $uid]));
    }

    // Someone taken for another numbered before them no longer carries the id on the papers of that other
    public function testTwoPeoplePartTheirIdOnThePapers(): void
    {
        $this->importAfter(str_replace('@I1@', '@I9@', self::TREE));
        $this->importAfter(self::TREE);
        $this->importAfter(self::OTHER);
        $this->assertSame('I9', TestEntityManager::person($this->entityManager, 'I1')->getReference());

        $open = $this->importChecks->open()[0];
        $this->importChecks->resolve($open['log'], $open['index'], ImportChecks::DIFFERENT);
        $this->entityManager->clear();

        $this->assertSame('I1', TestEntityManager::person($this->entityManager, 'I1')->getReference());
    }

    // An answer that pairs nothing anew leaves the uids as the import gave them
    public function testAnAnswerKeepingThePairingChangesNoUid(): void
    {
        $this->importAfter(self::TREE);
        $former = TestEntityManager::uidOf($this->entityManager, 'I1');
        $this->importAfter(self::OTHER);

        $open = $this->importChecks->open();
        $this->importChecks->resolve($open[0]['log'], $open[0]['index'], ImportChecks::SAME);
        $this->entityManager->clear();

        $this->assertSame($former, TestEntityManager::uidOf($this->entityManager, 'I1'));
        $this->assertSame([], $this->importChecks->open());
    }

    // Of two pairs waiting, the one whose person is gone since is left out, no person being loaded one by one
    public function testAPairWhosePersonIsGoneIsLeftOut(): void
    {
        $this->importAfter(self::TREE);
        $this->importAfter(str_replace('Paul /Item/', 'Carl /Third/', self::OTHER));
        $this->assertCount(2, $this->importChecks->open());

        $this->entityManager->createQuery('DELETE FROM ' . Person::class . ' p WHERE p.uid = :uid')->setParameter('uid', TestEntityManager::uidOf($this->entityManager, 'I1'))->execute();
        $this->entityManager->clear();

        $this->assertSame(['Carl THIRD'], array_column($this->importChecks->open(), 'name'));
        $this->assertArrayNotHasKey(Person::class, $this->entityManager->getUnitOfWork()->getIdentityMap());
    }

    // A pair unknown, an answer unknown or given twice are refused
    public function testWrongAnswersAreRefused(): void
    {
        $this->importAfter(self::TREE);
        $this->importAfter(self::OTHER);
        $open = $this->importChecks->open()[0];

        foreach ([[$open['log'] + 1, 0, ImportChecks::SAME], [$open['log'], 9, ImportChecks::SAME], [$open['log'], 0, 'maybe']] as [$log, $index, $answer]) {
            try {
                $this->importChecks->resolve($log, $index, $answer);
                $this->fail('The answer should be refused.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->importChecks->resolve($open['log'], $open['index'], ImportChecks::DIFFERENT);
        $this->expectException(\InvalidArgumentException::class);
        $this->importChecks->resolve($open['log'], $open['index'], ImportChecks::SAME);
    }

    // Each pair knows the history its import wrote
    public function testAPairKnowsTheHistoryOfItsImport(): void
    {
        $this->importAfter(self::TREE);
        $this->importAfter(self::OTHER);
        $check = $this->lastLog()->getChecks()[0];
        $ids = array_map(static fn (HistoryEntry $entry): ?int => $entry->getId(), $this->entityManager->getRepository(HistoryEntry::class)->findAll());

        $this->assertLessThan($check['until'], $check['since']);
        $this->assertSame(max($ids), $check['until']);
    }
}
