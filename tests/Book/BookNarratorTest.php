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
        $this->assertStringContainsString('Il est le fils de MARTIN Émile et GIRARD Louise.', $life);
        $this->assertStringContainsString('Il épousa ROUX Marie', $life);
    }

    public function testAWomanIsToldInTheFeminineWithoutHerParentsWhenNotAsked(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $life = $this->narrator()->life($this->person($tree, 'I9'), $tree, false);

        $this->assertStringContainsString('Elle est née', $life);
        $this->assertStringContainsString('Elle épousa MARTIN Henri', $life);
        $this->assertStringNotContainsString('fille de', $life);
    }

    public function testNamesAreJoined(): void
    {
        $tree = FamilyTree::load($this->entityManager);
        $narrator = $this->narrator();

        $this->assertSame('MARTIN Louis', $narrator->names([$this->person($tree, 'I1')]));
        $this->assertSame('MARTIN Louis, BERNARD Claire et MARTIN Hugo', $narrator->names([$this->person($tree, 'I1'), $this->person($tree, 'I2'), $this->person($tree, 'I3')]));
    }
}
