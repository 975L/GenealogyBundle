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
use c975L\GenealogyBundle\Entity\Person;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The tree read once: ancestors by Sosa number, unions and children
#[RequiresPhpExtension('pdo_sqlite')]
class FamilyTreeTest extends BookTestCase
{
    private FamilyTree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tree = FamilyTree::load($this->entityManager);
    }

    public function testTheAncestorsAreNumberedBySosa(): void
    {
        $ancestors = array_map(static fn (Person $person): string => $person->getXref(), $this->tree->ancestors($this->person($this->tree, 'I1')));

        $this->assertSame([1 => 'I1', 2 => 'I6', 3 => 'I7', 4 => 'I8', 5 => 'I9', 6 => 'I10', 7 => 'I11', 8 => 'I12', 9 => 'I13', 12 => 'I14', 13 => 'I15'], $ancestors);
    }

    public function testUnionsAndChildren(): void
    {
        $louis = $this->person($this->tree, 'I1');

        $this->assertSame('I2', $this->tree->unions($louis)[0]['spouse']?->getXref());
        $this->assertSame(['I3', 'I4'], array_map(static fn (Person $person): string => $person->getXref(), $this->tree->children($louis)));
        $this->assertSame([], $this->tree->unions($this->person($this->tree, 'I3')));
        $this->assertNull($this->tree->get('I999'));
    }

    public function testSomeoneTheirOwnAncestorDoesNotClimbForever(): void
    {
        $grandson = $this->person($this->tree, 'I1');
        $this->person($this->tree, 'I8')->getParentFamily()?->setSpouses($grandson, null);

        $this->assertSame([1], array_keys($this->tree->ancestors($grandson), $grandson, true));
    }
}
