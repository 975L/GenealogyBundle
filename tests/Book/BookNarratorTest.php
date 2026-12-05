<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\BookNarrator;
use c975L\GenealogyBundle\Book\FamilyTree;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// A life told in sentences, in the person's grammatical gender
#[RequiresPhpExtension('pdo_sqlite')]
class BookNarratorTest extends BookTestCase
{
    public function testAManIsToldWithHisEventsParentsAndUnions(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $life = $this->narrator()->life($this->person($tree, 'I8'), $tree, true);

        $this->assertStringContainsString('Il est né le 3 avril 1921 à Grenoble, France.', $life);
        $this->assertStringContainsString('Il était carpenter.', $life);
        $this->assertStringContainsString('Il est décédé le 9 octobre 1999 à Grenoble, France.', $life);
        $this->assertStringContainsString("Il est le fils d'Émile MARTIN et Louise GIRARD.", $life);
        $this->assertStringContainsString('Il épousa Marie ROUX', $life);
    }

    public function testAWomanIsToldInTheFeminineWithoutHerParentsWhenNotAsked(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $life = $this->narrator()->life($this->person($tree, 'I9'), $tree, false);

        $this->assertStringContainsString('Elle est née', $life);
        $this->assertStringContainsString('Elle épousa Henri MARTIN', $life);
        $this->assertStringNotContainsString('fille de', $life);
    }

    // A French name starting with a vowel elides the word before it
    public function testAVowelIsTold(): void
    {
        $this->assertSame('yes', BookNarrator::vowel('Émile MARTIN'));
        $this->assertSame('yes', BookNarrator::vowel('anne'));
        $this->assertSame('no', BookNarrator::vowel('Louis MARTIN'));
        $this->assertSame('no', BookNarrator::vowel(''));
    }

    public function testNamesAreJoined(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $narrator = $this->narrator();

        $this->assertSame('Louis MARTIN', $narrator->names([$this->person($tree, 'I1')]));
        $this->assertSame('Louis MARTIN, Claire BERNARD et Hugo MARTIN', $narrator->names([$this->person($tree, 'I1'), $this->person($tree, 'I2'), $this->person($tree, 'I3')]));
    }
}
