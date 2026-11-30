<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;

// People linked in memory, no database: each one named after its role in the tree
final class ChartFixture
{
    public static function person(string $xref, Sex $sex = Sex::Unknown, ?int $birth = null, ?int $death = null): Person
    {
        return new Person($xref)->setName('Given-' . $xref, 'SURNAME-' . $xref)->setSex($sex)->setLifeSpan($birth, $death, null !== $death);
    }

    // Gives a person their parents, either possibly missing
    public static function parents(Person $child, ?Person $father, ?Person $mother): void
    {
        $child->setParentFamily(new Family('F-' . $child->getXref())->setSpouses($father, $mother));
    }

    // A root, both parents, the four grandparents and a long paternal line above the father's father
    public static function tree(int $paternalLine = 6): Person
    {
        $root = self::person('root', Sex::Male, 1970);
        $father = self::person('father', Sex::Male, 1944);
        $mother = self::person('mother', Sex::Female, 1947);
        self::parents($root, $father, $mother);
        $grandparents = array_map(static fn (string $xref): Person => self::person($xref, str_ends_with($xref, 'f') ? Sex::Male : Sex::Female, 1900, 1980), ['ff', 'fm', 'mf', 'mm']);
        self::parents($father, $grandparents[0], $grandparents[1]);
        self::parents($mother, $grandparents[2], $grandparents[3]);
        $child = $grandparents[0];
        for ($i = 1; $i <= $paternalLine; ++$i) {
            $parent = self::person('line-' . $i, Sex::Male, 1900 - 30 * $i);
            self::parents($child, $parent, null);
            $child = $parent;
        }

        return $root;
    }
}
