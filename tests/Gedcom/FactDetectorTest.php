<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The notable cases an import finds and writes as facts: each rule on a tree made for it, a fact added once, never written again, kept hidden, and removed when the tree no longer bears it out
#[RequiresPhpExtension('pdo_sqlite')]
class FactDetectorTest extends TestCase
{
    use KinshipTreeTrait;

    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Peter /OLD/
        1 SEX M
        1 BIRT
        2 DATE 1 JAN 1740
        1 FAMS @F1@
        0 @I2@ INDI
        1 NAME Mary /OLD/
        1 SEX F
        1 FAMS @F1@
        0 @I3@ INDI
        1 NAME Anne /OLD/
        1 SEX F
        1 BIRT
        2 DATE 18 FEB 1812
        1 DEAT
        2 DATE 18 FEB 1812
        1 FAMC @F1@
        0 @I4@ INDI
        1 NAME Louis /OLD/
        1 SEX M
        1 BIRT
        2 DATE 18 FEB 1812
        1 DEAT
        2 DATE 3 MAR 1890
        1 FAMC @F1@
        0 @I5@ INDI
        1 NAME John /REPUBLIC/
        1 SEX M
        1 BIRT
        2 DATE 26 OCT 1803
        2 PLAC Paris, France
        0 @I6@ INDI
        1 NAME Rose /ALONE/
        1 SEX F
        1 DEAT Y
        1 NOTE Abandonnée à la naissance, à la Tour de l'hospice
        1 FAMC @F2@
        0 @I7@ INDI
        1 NAME Jane /ALONE/
        1 SEX F
        1 FAMS @F2@
        1 FAMS @F6@
        0 @I8@ INDI
        1 NAME Old /LIFE/
        1 SEX M
        1 BIRT
        2 DATE 1 JAN 1800
        1 DEAT
        2 DATE 2 JAN 1900
        0 @I9@ INDI
        1 NAME Paul /MANY/
        1 SEX M
        1 FAMS @F3@
        1 FAMS @F4@
        1 FAMS @F5@
        0 @I10@ INDI
        1 NAME Item /ONE/
        1 SEX F
        1 FAMS @F3@
        0 @I11@ INDI
        1 NAME Item /TWO/
        1 SEX F
        1 FAMS @F4@
        0 @I12@ INDI
        1 NAME Item /THREE/
        1 SEX F
        1 FAMS @F5@
        0 @I13@ INDI
        1 NAME Living /ALONE/
        1 SEX M
        1 FAMC @F6@
        0 @F1@ FAM
        1 HUSB @I1@
        1 WIFE @I2@
        1 CHIL @I3@
        1 CHIL @I4@
        0 @F2@ FAM
        1 WIFE @I7@
        1 CHIL @I6@
        0 @F3@ FAM
        1 HUSB @I9@
        1 WIFE @I10@
        0 @F4@ FAM
        1 HUSB @I9@
        1 WIFE @I11@
        0 @F5@ FAM
        1 HUSB @I9@
        1 WIFE @I12@
        0 @F6@ FAM
        1 WIFE @I7@
        1 CHIL @I13@
        0 TRLR
        GED;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
    }

    private function import(string $content, bool $force = false): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ged');
        file_put_contents($path, $content);
        $this->importer($this->entityManager)->import($path, $force);
        unlink($path);
        $this->entityManager->clear();
    }

    // The facts found, "rule|xref" => content
    /** @return array<string, ?string> */
    private function found(): array
    {
        $facts = [];
        foreach ($this->entityManager->getRepository(Fact::class)->findAll() as $fact) {
            if (null !== $fact->getRule()) {
                $facts[$fact->getRule() . '|' . TestEntityManager::xrefOf($this->entityManager, $fact->getUid())] = $fact->getContent();
            }
        }
        ksort($facts);

        return $facts;
    }

    public function testEachRuleFindsItsCase(): void
    {
        $this->import(self::TREE);

        $this->assertSame([
            'abandoned|I6' => "Abandonnée à la naissance, à la Tour de l'hospice",
            'centenarian|I8' => 'Centenaire : 100 ans',
            'old_father|I3' => 'Père âgé de 72 ans à la naissance',
            'old_father|I4' => 'Père âgé de 72 ans à la naissance',
            'republican|I5' => 'Naissance sous le calendrier républicain : 3 brumaire an XII',
            'short_life|I3' => 'Décès le jour de sa naissance',
            'twins|I3' => 'Jumelle de Louis OLD',
            'twins|I4' => 'Jumeau de Anne OLD',
            'unions|I9' => '3 unions',
            'unknown_father|I6' => 'Père inconnu',
        ], $this->found());
    }

    // First cousins married are told on the husband, both named; half first cousins as a half-blood tie
    public function testCloseBloodRelativesMarriedAreFound(): void
    {
        $this->entityManager = $this->kinshipTree();
        $implexes = $this->entityManager->getRepository(Fact::class)->findBy(['rule' => 'implex']);

        $this->assertNotEmpty($implexes);
        foreach ($implexes as $fact) {
            $this->assertStringContainsString(' & ', (string) $fact->getPerson());
            $this->assertStringStartsWith('Union entre parents par le sang : ', (string) $fact->getContent());
        }
        $this->assertContains(true, array_map(static fn (Fact $fact): bool => str_ends_with((string) $fact->getContent(), '(demi-parenté)'), $implexes));
    }

    // A fact found is dated the day its person joined the tree, written once, kept hidden, and a fact written on the site is never touched
    public function testAFactFoundIsNeverWrittenAgain(): void
    {
        $this->entityManager->persist(new Fact()->setDate(new \DateTimeImmutable('2020-01-01'))->setPerson('Someone')->setUid('0193f2c1-0000-7000-8000-000000000006')->setContent('item-1'));
        $this->entityManager->flush();
        $this->import(self::TREE);

        $centenarian = $this->entityManager->getRepository(Fact::class)->findOneBy(['rule' => 'centenarian']);
        $this->assertSame(new \DateTimeImmutable('today')->format('Y-m-d'), $centenarian?->getDate()?->format('Y-m-d'));
        $centenarian->setContent('item-2');
        $this->entityManager->getRepository(Fact::class)->findOneBy(['rule' => 'unions'])?->setHidden(true);
        $this->entityManager->flush();

        $this->import(self::TREE, true);

        $this->assertSame('item-2', $this->found()['centenarian|I8']);
        $this->assertTrue($this->entityManager->getRepository(Fact::class)->findOneBy(['rule' => 'unions'])?->isHidden());
        $this->assertCount(11, $this->entityManager->getRepository(Fact::class)->findAll());
        $this->assertSame('item-1', $this->entityManager->getRepository(Fact::class)->findOneBy(['rule' => null])?->getContent());
    }

    // A case the tree no longer bears out has its fact removed, the others kept
    public function testAFactNoLongerBorneOutIsRemoved(): void
    {
        $this->import(self::TREE);
        $this->import(str_replace("2 DATE 2 JAN 1900\n", "2 DATE 2 JAN 1890\n", self::TREE));

        $this->assertArrayNotHasKey('centenarian|I8', $this->found());
        $this->assertArrayHasKey('unions|I9', $this->found());
    }

    // Nothing told of a living person with a mother alone, nor of a qualified date
    public function testUncertainCasesAreLeftOut(): void
    {
        $this->import(str_replace('2 DATE 1 JAN 1800', '2 DATE ABT 1800', self::TREE));

        $this->assertArrayNotHasKey('unknown_father|I13', $this->found());
        $this->assertArrayNotHasKey('centenarian|I8', $this->found());
    }
}
