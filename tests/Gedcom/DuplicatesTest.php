<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\Duplicate;
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Tests\Fixtures\SuccessiveImportsTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The people who may be one, found after each import and answered by a human
#[RequiresPhpExtension('pdo_sqlite')]
class DuplicatesTest extends TestCase
{
    use SuccessiveImportsTrait;

    // Jean Item twice, written with other accents and case, a father and his son of the same name, two namesakes of other parents, two of each sex and two born three years apart
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Jean-Émile /Item/
        1 SEX M
        1 BIRT
        2 DATE 1850
        0 @I2@ INDI
        1 NAME jean-emile  /ITEM/
        1 BIRT
        2 DATE 1851
        0 @I3@ INDI
        1 NAME Paul /Catalog/
        1 SEX M
        0 @I4@ INDI
        1 NAME Paul /Catalog/
        1 SEX M
        1 FAMC @F1@
        0 @F1@ FAM
        1 HUSB @I3@
        1 CHIL @I4@
        0 @I5@ INDI
        1 NAME Anna /Other/
        1 FAMC @F2@
        0 @I6@ INDI
        1 NAME Anna /Other/
        1 FAMC @F3@
        0 @F2@ FAM
        1 HUSB @I3@
        0 @F3@ FAM
        1 HUSB @I1@
        0 @I7@ INDI
        1 NAME Marie /Item/
        1 SEX F
        0 @I8@ INDI
        1 NAME Marie /Item/
        1 SEX M
        0 @I9@ INDI
        1 NAME Luc /Item/
        1 BIRT
        2 DATE 1800
        0 @I10@ INDI
        1 NAME Luc /Item/
        1 BIRT
        2 DATE 1803
        0 TRLR

        GED;

    // Jean Item merged in the genealogy software
    private const string MERGED = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Jean-Émile /Item/
        1 SEX M
        1 BIRT
        2 DATE 1850
        0 TRLR

        GED;

    private Duplicates $duplicates;

    protected function setUp(): void
    {
        $this->startImports();
        $this->duplicates = new Duplicates($this->entityManager);
    }

    // Only the two Jean Item are one person: case, accents and spaces aside, a sex unknown and a birth a year apart
    public function testTheImportFindsTheNamesakes(): void
    {
        $this->importAfter(self::TREE);

        $open = $this->duplicates->open();
        $this->assertCount(1, $open);
        $this->assertNull($open[0]['answer']);
        $this->assertEqualsCanonicalizing(['I1', 'I2'], [$open[0]['person']->getXref(), $open[0]['other']->getXref()]);
    }

    // A file repeating one name tells no more pairs than the bound
    public function testARepeatedNameStopsAtTheBound(): void
    {
        $people = array_map(static fn (int $number): string => "0 @I{$number}@ INDI\n1 NAME Jean /Item/\n", range(1, 120));
        $this->importAfter("0 HEAD\n" . implode('', $people) . "0 TRLR\n");

        $this->assertSame(Duplicates::MAX_PAIRS, $this->entityManager->getRepository(Duplicate::class)->count([]));
    }

    // Two people answered stay answered through the next imports and leave the list
    public function testTwoPeopleAreNeverAskedAgain(): void
    {
        $this->importAfter(self::TREE);
        $this->duplicates->resolve($this->duplicates->open()[0]['id'], Duplicate::DIFFERENT);
        $this->entityManager->clear();
        $this->importAfter(self::TREE, true);

        $this->assertSame([], $this->duplicates->open());
        $this->assertSame(Duplicate::DIFFERENT, $this->entityManager->getRepository(Duplicate::class)->findOneBy([])?->getAnswer());
    }

    // One person answered stays listed to be merged, until the import of the merged tree removes the pair
    public function testOnePersonIsListedUntilMerged(): void
    {
        $this->importAfter(self::TREE);
        $this->duplicates->resolve($this->duplicates->open()[0]['id'], Duplicate::SAME);
        $this->entityManager->clear();

        $this->assertSame(Duplicate::SAME, $this->duplicates->open()[0]['answer']);

        $this->importAfter(self::MERGED);
        $this->assertSame(0, $this->entityManager->getRepository(Duplicate::class)->count([]));
    }

    // A pair unanswered that is no longer alike is removed by the next import
    public function testAPairNoLongerAlikeIsRemoved(): void
    {
        $this->importAfter(self::TREE);
        $this->importAfter(str_replace('2 DATE 1851', '2 DATE 1860', self::TREE));

        $this->assertSame(0, $this->entityManager->getRepository(Duplicate::class)->count([]));
    }

    // A uid moved by an answer to the import checks moves in the pair, which the next import keeps
    public function testAMovedUidKeepsTheAnswer(): void
    {
        $this->importAfter(self::TREE);
        $pair = $this->duplicates->open()[0];
        $this->duplicates->resolve($pair['id'], Duplicate::DIFFERENT);
        $moved = $pair['other']->getUid();
        TestEntityManager::withSiteTables($this->entityManager);
        TestEntityManager::uidBackfill($this->entityManager)->move([$moved => 'item-1']);
        $this->entityManager->clear();

        $duplicate = $this->entityManager->getRepository(Duplicate::class)->findOneBy([]);
        $this->assertContains('item-1', [$duplicate?->getUid(), $duplicate?->getOtherUid()]);
    }

    // An answer given twice, or neither answer, is refused
    public function testAWrongAnswerIsRefused(): void
    {
        $this->importAfter(self::TREE);
        $id = $this->duplicates->open()[0]['id'];

        try {
            $this->duplicates->resolve($id, 'maybe');
            $this->fail('An answer other than same or different is refused.');
        } catch (\InvalidArgumentException) {
        }
        $this->duplicates->resolve($id, Duplicate::SAME);
        $this->expectException(\InvalidArgumentException::class);
        $this->duplicates->resolve($id, Duplicate::DIFFERENT);
    }
}
