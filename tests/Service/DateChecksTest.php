<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\DateChecks;
use c975L\GenealogyBundle\Tests\Fixtures\SuccessiveImportsTrait;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The dates of the tree that cannot be, each read against the person it concerns, their child or their spouse
#[RequiresPhpExtension('pdo_sqlite')]
class DateChecksTest extends TestCase
{
    use SuccessiveImportsTrait;

    // A father born after his son and dead two years before him, a mother of 60, a union before the husband's birth and after the wife's death, and someone dead at 120
    private const string TREE = <<<'GED'
        0 HEAD
        0 @I1@ INDI
        1 NAME Paul /Catalog/
        1 SEX M
        1 BIRT
        2 DATE 1890
        1 DEAT
        2 DATE 1898
        0 @I2@ INDI
        1 NAME Anna /Item/
        1 SEX F
        1 BIRT
        2 DATE 1840
        1 DEAT
        2 DATE 1880
        0 @I3@ INDI
        1 NAME Jean /Catalog/
        1 BIRT
        2 DATE 1900
        1 FAMC @F1@
        0 @I4@ INDI
        1 NAME Zoe /Other/
        1 BIRT
        2 DATE 1700
        1 DEAT
        2 DATE 1820
        0 @F1@ FAM
        1 HUSB @I1@
        1 WIFE @I2@
        1 CHIL @I3@
        1 MARR
        2 DATE 1885
        0 TRLR

        GED;

    public function testEveryDateThatCannotBeIsListedByName(): void
    {
        $this->startImports();
        $this->importAfter(self::TREE);

        $issues = array_map(static fn (array $issue): array => [$issue['person']->getXref(), $issue['issue'], $issue['parameters'], $issue['other']?->getXref()], new DateChecks($this->entityManager)->all());

        $this->assertEqualsCanonicalizing([
            ['I1', 'parent_too_young', ['%age%' => 10], 'I3'],
            ['I1', 'born_after_death', ['%year%' => 1898], 'I3'],
            ['I1', 'married_before_birth', ['%year%' => 1885], 'I2'],
            ['I2', 'mother_too_old', ['%age%' => 60], 'I3'],
            ['I2', 'born_after_death', ['%year%' => 1880], 'I3'],
            ['I2', 'married_after_death', ['%year%' => 1885], 'I1'],
            ['I4', 'too_old', ['%age%' => 120], null],
        ], $issues);
        $this->assertSame(['I1', 'I1', 'I1', 'I2', 'I2', 'I2', 'I4'], array_column($issues, 0));
    }

    public function testAFatherMayDieAYearBeforeTheBirth(): void
    {
        $this->startImports();
        $this->importAfter(str_replace('2 DATE 1898', '2 DATE 1899', self::TREE));

        $issues = array_map(static fn (array $issue): string => $issue['person']->getXref() . ':' . $issue['issue'], new DateChecks($this->entityManager)->all());

        $this->assertNotContains('I1:born_after_death', $issues);
        $this->assertContains('I2:born_after_death', $issues);
    }
}
