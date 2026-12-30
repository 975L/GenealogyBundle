<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\RecordMatcher;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// Each person and family keeps their uid from an import to the next, whatever id the genealogy software numbers them with this time
#[RequiresPhpExtension('pdo_sqlite')]
class RecordMatcherTest extends TestCase
{
    use KinshipTreeTrait;

    // A couple and their twins
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Paul /Item/
        1 FAMS @F1@
        0 @I2@ INDI
        1 NAME Anna /Catalog/
        1 FAMS @F1@
        0 @I3@ INDI
        1 NAME Louis /Item/
        1 BIRT
        2 DATE 3 MAR 1901
        1 FAMC @F1@
        0 @I4@ INDI
        1 NAME Louise /Item/
        1 BIRT
        2 DATE 3 MAR 1901
        1 FAMC @F1@
        0 @F1@ FAM
        1 HUSB @I1@
        1 WIFE @I2@
        1 CHIL @I3@
        1 CHIL @I4@
        0 TRLR

        GED;

    private EntityManager $entityManager;

    private GedcomImporter $importer;

    private string $folder;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
        $this->importer = $this->importer($this->entityManager);
        $this->folder = sys_get_temp_dir() . '/genealogy-matcher-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    private function import(string $tree): void
    {
        $path = $this->folder . '/' . bin2hex(random_bytes(4)) . '.ged';
        new Filesystem()->dumpFile($path, $tree);
        $this->importer->import($path, true);
        $this->entityManager->clear();
    }

    // The uids of the people by their name
    /** @return array<string, string> */
    private function uids(): array
    {
        $uids = [];
        foreach ($this->entityManager->getRepository(Person::class)->findAll() as $person) {
            $uids[$person->getFullName()] = $person->getUid();
        }
        ksort($uids);

        return $uids;
    }

    // The ids of the people by their name
    /** @return array<string, string> */
    private function xrefs(): array
    {
        $xrefs = [];
        foreach ($this->entityManager->getRepository(Person::class)->findAll() as $person) {
            $xrefs[$person->getFullName()] = $person->getXref();
        }

        return $xrefs;
    }

    /** @return list<array<string, mixed>> */
    private function checks(): array
    {
        return $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending])?->getChecks() ?? [];
    }

    // The tree with its ids written anew
    private static function renumbered(string $tree, array $xrefs): string
    {
        return strtr($tree, $xrefs);
    }

    // A person deleted in the software shifts the ids of those after them, each keeping their uid all the same
    public function testADeletionShiftingTheIdsKeepsTheUids(): void
    {
        $this->import(self::TREE);
        $uids = $this->uids();
        $family = $this->entityManager->getRepository(Family::class)->findOneBy([])?->getUid();

        $this->import(self::renumbered(preg_replace('/0 @I1@ INDI\n1 NAME Paul \/Item\/\n1 FAMS @F1@\n|1 HUSB @I1@\n/', '', self::TREE) ?? '', ['@I2@' => '@I1@', '@I3@' => '@I2@', '@I4@' => '@I3@']));

        unset($uids['Paul ITEM']);
        $this->assertSame($uids, $this->uids());
        $this->assertSame(['Anna CATALOG' => 'I1', 'Louis ITEM' => 'I2', 'Louise ITEM' => 'I3'], array_intersect_key($this->xrefs(), $uids));
        $this->assertSame($family, $this->entityManager->getRepository(Family::class)->findOneBy([])?->getUid());
        $this->assertSame([], $this->checks());
    }

    // The ids shuffled, each person is found again by their fingerprint, twins apart
    public function testShuffledIdsKeepTheUids(): void
    {
        $this->import(self::TREE);
        $uids = $this->uids();

        $this->import(self::renumbered(self::TREE, ['@I1@' => '@I4@', '@I2@' => '@I3@', '@I3@' => '@I1@', '@I4@' => '@I2@']));

        $this->assertSame($uids, $this->uids());
        $this->assertSame('I1', $this->xrefs()['Louis ITEM']);
        $this->assertSame([], $this->checks());
    }

    // The first id of each person stays the one written on their papers, however many times the software numbers them again
    public function testTheFirstIdStaysOnThePapers(): void
    {
        $this->import(self::TREE);
        $this->import(self::renumbered(self::TREE, ['@I1@' => '@I4@', '@I2@' => '@I3@', '@I3@' => '@I1@', '@I4@' => '@I2@']));
        $this->import(self::renumbered(self::TREE, ['@I1@' => '@I5@', '@I2@' => '@I6@', '@I3@' => '@I7@', '@I4@' => '@I8@']));

        $references = [];
        foreach ($this->entityManager->getRepository(Person::class)->findAll() as $person) {
            $references[$person->getFullName()] = $person->getReference();
        }
        ksort($references);
        $this->assertSame(['Anna CATALOG' => 'I2', 'Louis ITEM' => 'I3', 'Louise ITEM' => 'I4', 'Paul ITEM' => 'I1'], $references);
        $this->assertSame('I7', $this->xrefs()['Louis ITEM']);
    }

    // The _UID of the file pairs a person whatever their id and names became
    public function testTheUidOfTheFileComesFirst(): void
    {
        $tree = str_replace("1 NAME Louis /Item/\n", "1 NAME Louis /Item/\n1 _UID ABC123\n", self::TREE);
        $this->import($tree);
        $uid = $this->uids()['Louis ITEM'];

        $this->import(self::renumbered(str_replace(['1 NAME Louis /Item/', '2 DATE 3 MAR 1901'], ['1 NAME Ludovic /Other/', '2 DATE 1902'], $tree), ['@I3@' => '@I9@']));

        $this->assertSame($uid, $this->uids()['Ludovic OTHER']);
        $this->assertSame('ABC123', TestEntityManager::person($this->entityManager, 'I9')->getFileUid());
    }

    // Someone whose names were corrected keeps their id and uid, told to check
    public function testACorrectedNameIsKeptAndToldToCheck(): void
    {
        $this->import(self::TREE);
        $uid = $this->uids()['Louis ITEM'];

        $this->import(str_replace('1 NAME Louis /Item/', '1 NAME Lewis /Item/', self::TREE));

        $this->assertSame($uid, $this->uids()['Lewis ITEM']);
        $this->assertSame([RecordMatcher::KEPT, $uid, 'I3'], [$this->checks()[0]['kind'], $this->checks()[0]['uid'], $this->checks()[0]['xref']]);
    }

    // Homonyms of one birth, all told alike those of the former file, stop at the bound
    public function testHomonymsByThousandsStopAtTheBound(): void
    {
        $people = static fn (string $prefix): string => "0 HEAD\n" . implode('', array_map(static fn (int $number): string => "0 @{$prefix}{$number}@ INDI\n1 NAME Jean /Item/\n1 BIRT\n2 DATE 1850\n", range(1, 40))) . "0 TRLR\n";
        $this->import($people('I'));

        $this->import($people('P'));

        $this->assertCount(RecordMatcher::MAX_CHECKS, $this->checks());
    }

    // Homonyms born the same day of the same parents keep their uid on their id
    public function testHomonymsKeepTheirUidOnTheirId(): void
    {
        $tree = str_replace('1 NAME Louise /Item/', '1 NAME Louis /Item/', self::TREE);
        $this->import($tree);
        $uids = [TestEntityManager::uidOf($this->entityManager, 'I3'), TestEntityManager::uidOf($this->entityManager, 'I4')];

        $this->import($tree);

        $this->assertSame($uids, [TestEntityManager::uidOf($this->entityManager, 'I3'), TestEntityManager::uidOf($this->entityManager, 'I4')]);
        $this->assertSame([], $this->checks());
    }
}
