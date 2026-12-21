<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Chart\BranchPalette;
use c975L\GenealogyBundle\Chart\TreeLayout;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The trees laid out sideways: the person on the left, a generation per column, no two boxes of a column overlapping, the hourglass with the ancestors on the left, and someone met again by another branch drawn alone, pointing to their first place
#[RequiresPhpExtension('pdo_sqlite')]
class TreeLayoutTest extends TestCase
{
    // A text of the bundle written as its key and its parameters, enough to read what a box says
    private static function trans(): \Closure
    {
        return static fn (string $key, array $parameters): string => trim($key . ' ' . implode(' ', $parameters));
    }

    // The boxes by the name they carry
    /** @return array<string, array<string, mixed>> */
    private static function boxes(TreeLayout $layout): array
    {
        $boxes = [];
        foreach ($layout->boxes as $box) {
            $boxes[$box['lines'][0]['text']] ??= $box;
        }

        return $boxes;
    }

    // No box over another one, every box inside the extent
    private function assertLaidOut(TreeLayout $layout): void
    {
        foreach ($layout->boxes as $index => $box) {
            $this->assertGreaterThanOrEqual($layout->extent[0], $box['x']);
            $this->assertLessThanOrEqual($layout->extent[3], $box['y'] + $layout->boxHeight);
            foreach (\array_slice($layout->boxes, $index + 1) as $other) {
                $this->assertFalse(abs($other['x'] - $box['x']) < $layout->boxWidth && abs($other['y'] - $box['y']) < $layout->boxHeight, $box['lines'][0]['text'] . ' / ' . $other['lines'][0]['text']);
            }
        }
    }

    public function testTheAncestorsToTheRight(): void
    {
        $tree = FamilyTree::load(TestEntityManager::withDemoTree());
        $person = $tree->get('I1') ?? throw new \LogicException();
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $person, $tree, self::trans());
        $boxes = self::boxes($layout);
        $name = static fn (?Person $someone): string => trim(($someone?->getGivenNames() ?? '') . ' ' . mb_strtoupper($someone?->getSurname() ?? ''));
        $root = $boxes[$name($person)];
        $father = $boxes[$name($person->getFather())];
        $mother = $boxes[$name($person->getMother())];

        $this->assertSame(0.0, $root['x']);
        $this->assertGreaterThan($root['x'], $father['x']);
        $this->assertSame($father['x'], $mother['x']);
        $this->assertEqualsWithDelta(($father['y'] + $mother['y']) / 2, $root['y'], 0.001);
        $this->assertStringContainsString((string) $person->getFather()?->getXref(), $father['lines'][1]['text']);
        $this->assertCount(2, $root['lines']);
        $this->assertNotEmpty($layout->links);
        $this->assertLaidOut($layout);
    }

    // The dates in full beside their ticks, a long id after them cut to the box rather than spilling out of it
    public function testTheDatesHoldInTheirBox(): void
    {
        $person = new Person(str_repeat('item-1 ', 30))->setName('Given-root', 'SURNAME-root')->setSex(Sex::Male)->setLifeSpan(1970, 2044, true)->setLifeDates('1970-01-31', '2044-10-02');
        ChartFixture::parents($person, ChartFixture::person('father', Sex::Male, 1944)->setLifeDates('1944-12-25', null), null);
        $trans = static fn (string $key, array $parameters): string => $key;
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $person, new FamilyTree(), $trans, static fn (Person | Family $record, string $date): string => 'https://example.test/' . $date);

        $root = self::boxes($layout)['Given-root SURNAME-ROOT']['lines'][1];
        $this->assertStringStartsWith('31/01/1970 – 02/10/2044 · item-1', $root['text']);
        $this->assertStringEndsWith('…', $root['text']);
        $this->assertSame(['act' => 'https://example.test/death'], $root['parts'][2]);
        foreach (array_merge(...array_column($layout->boxes, 'lines')) as $line) {
            $this->assertLessThanOrEqual($layout->boxWidth - 4, TreeLayout::width($line) - 0.001);
        }
    }

    // The longest dates the boxes print, qualified on both ends, held whole in their box
    public function testTheQualifiedDatesHoldInTheirBox(): void
    {
        $person = ChartFixture::person('root', Sex::Male, 1944, 2044)->setLifeDates('before 1944-10-02', 'after 2044-11-03');
        ChartFixture::parents($person, ChartFixture::person('father', Sex::Male, 1900)->setLifeDates('between 1900 1905', null), null);
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $person, new FamilyTree(), EventActs::translator(TestTwig::translator()), static fn (Person | Family $record, string $date): string => 'https://example.test/' . $date);

        $this->assertStringStartsWith('av. 02/10/1944 – ap. 03/11/2044', self::boxes($layout)['Given-root SURNAME-ROOT']['lines'][1]['text']);
        $this->assertStringStartsWith('1900/1905', self::boxes($layout)['Given-father SURNAME-FATHER']['lines'][1]['text']);
        foreach (array_merge(...array_column($layout->boxes, 'lines')) as $line) {
            $this->assertLessThanOrEqual($layout->boxWidth - 4, TreeLayout::width($line) - 0.001);
        }
    }

    // The descendants to the right with their spouses, the hourglass with the ancestors on the left and the person drawn once
    public function testTheDescendantsAndTheHourglass(): void
    {
        $tree = FamilyTree::load(TestEntityManager::withDemoTree());
        $person = $tree->get('I1') ?? throw new \LogicException();
        $descendants = TreeLayout::of(TreeLayout::DESCENDANTS, $person, $tree, self::trans());
        $hourglass = TreeLayout::of(TreeLayout::HOURGLASS, $person, $tree, self::trans());
        $root = self::boxes($hourglass)[trim($person->getGivenNames() . ' ' . mb_strtoupper($person->getSurname()))];

        // Every box, descendants and spouses alike, tells the id of its person
        foreach ($descendants->boxes as $box) {
            $this->assertMatchesRegularExpression('/\bI\d+$/', $box['lines'][1]['text']);
        }
        $this->assertSame(0.0, $descendants->extent[0]);
        $this->assertGreaterThan(0.0, $descendants->extent[2] - $descendants->boxWidth);
        $this->assertLaidOut($descendants);
        $this->assertLessThan(0.0, $hourglass->extent[0]);
        $this->assertGreaterThan($root['x'] + $hourglass->boxWidth, $hourglass->extent[2]);
        $this->assertSame(1, \count(array_filter($hourglass->boxes, static fn (array $box): bool => $box['x'] === $root['x'] && $box['y'] === $root['y'])));
        // The spouse in a box of their own under the person
        $spouses = array_filter($hourglass->boxes, static fn (array $box): bool => $box['x'] === $root['x'] && $box['y'] > $root['y'] && str_starts_with($box['lines'][0]['text'], '× '));
        $this->assertCount(1, $spouses);
        $this->assertLaidOut($hourglass);
    }

    // An ancestor met again through both parents drawn once with their own parents, then alone with their id, saying they are already in the tree
    public function testAnAncestorMetAgain(): void
    {
        $root = ChartFixture::person('root', Sex::Male);
        $father = ChartFixture::person('father', Sex::Male);
        $mother = ChartFixture::person('mother', Sex::Female);
        $grandfather = ChartFixture::person('ff', Sex::Male);
        ChartFixture::parents($root, $father, $mother);
        ChartFixture::parents($father, $grandfather, null);
        ChartFixture::parents($mother, $grandfather, null);
        ChartFixture::parents($grandfather, ChartFixture::person('line', Sex::Male), null);
        $layout = TreeLayout::of(TreeLayout::ANCESTORS, $root, FamilyTree::load(TestEntityManager::create()), self::trans());

        $texts = array_map(static fn (array $box): string => $box['lines'][1]['text'], $layout->boxes);
        $this->assertContains('ff · chart.tree_same_as', $texts);
        $this->assertContains('line', $texts);
        $this->assertCount(1, array_keys($texts, 'line', true));
    }

    // A descendant reached by two lines (cousins married) drawn with their branch once, the second time alone
    public function testADescendantMetAgain(): void
    {
        $entityManager = TestEntityManager::create();
        $people = [];
        foreach (['P', 'A', 'B', 'X', 'Y', 'Z'] as $xref) {
            $people[$xref] = new Person($xref)->setName('Given', 'Name-' . $xref);
            $entityManager->persist($people[$xref]);
        }
        foreach ([['F1', 'P', null, ['A', 'B']], ['F2', 'A', null, ['X']], ['F3', 'B', null, ['Y']], ['F4', 'X', 'Y', ['Z']]] as [$xref, $husband, $wife, $children]) {
            $family = new Family($xref)->setSpouses($people[$husband], null !== $wife ? $people[$wife] : null);
            $entityManager->persist($family);
            foreach ($children as $child) {
                $people[$child]->setParentFamily($family);
            }
        }
        $entityManager->flush();
        $entityManager->clear();
        $tree = FamilyTree::load($entityManager);
        $layout = TreeLayout::of(TreeLayout::DESCENDANTS, $tree->get('P') ?? throw new \LogicException(), $tree, self::trans());

        $zs = array_values(array_filter($layout->boxes, static fn (array $box): bool => 'Given NAME-Z' === $box['lines'][0]['text']));
        $this->assertCount(2, $zs);
        $this->assertSame('Z · chart.tree_seen_elsewhere', $zs[1]['lines'][1]['text']);
        $this->assertLaidOut($layout);
    }

    // A person with two couples drawn once per couple, each box naming its spouse and leading to its own children, each child in their hue; joined by a bar on the ancestors' side of an hourglass
    public function testABoxPerCouple(): void
    {
        $entityManager = TestEntityManager::create();
        $people = [];
        foreach (['G', 'P', 'S', 'T', 'A', 'B'] as $xref) {
            $people[$xref] = new Person($xref)->setName('Given', 'Name-' . $xref);
            $entityManager->persist($people[$xref]);
        }
        foreach ([['F0', 'G', null, ['P']], ['F1', 'P', 'S', ['A']], ['F2', 'P', 'T', ['B']]] as [$xref, $husband, $wife, $children]) {
            $family = new Family($xref)->setSpouses($people[$husband], null !== $wife ? $people[$wife] : null);
            $entityManager->persist($family);
            foreach ($children as $child) {
                $people[$child]->setParentFamily($family);
            }
        }
        $entityManager->flush();
        $entityManager->clear();
        $tree = FamilyTree::load($entityManager, true);
        $person = $tree->get('P') ?? throw new \LogicException();

        $layout = TreeLayout::of(TreeLayout::DESCENDANTS, $person, $tree, self::trans());
        $couples = array_values(array_filter($layout->boxes, static fn (array $box): bool => 'Given NAME-P' === $box['lines'][0]['text']));
        $spouses = array_values(array_filter($layout->boxes, static fn (array $box): bool => str_starts_with($box['lines'][0]['text'], '× ')));
        $this->assertSame(['× Given NAME-S', '× Given NAME-T'], array_map(static fn (array $box): string => $box['lines'][0]['text'], $spouses));
        $this->assertSame([$couples[0]['y'] < $spouses[0]['y'], $spouses[0]['y'] < $couples[1]['y']], [true, true]);
        $this->assertSame([0.0, 0.0], array_column($couples, 'x'));
        $children = array_values(array_filter($layout->boxes, static fn (array $box): bool => \in_array($box['lines'][0]['text'], ['Given NAME-A', 'Given NAME-B'], true)));
        $this->assertLessThan($couples[1]['y'], $children[0]['y']);
        $this->assertGreaterThan($couples[0]['y'], $children[1]['y']);
        $this->assertLaidOut($layout);
        // Each child in their own hue as everywhere, the person grey and their spouses palest
        $colors = array_column($layout->boxes, 'rgb', 'uid');
        $this->assertSame(BranchPalette::descendant(BranchPalette::HUES[8], 1, Sex::Unknown), $colors[$people['A']->getUid()]);
        $this->assertSame(BranchPalette::descendant(BranchPalette::HUES[12], 1, Sex::Unknown), $colors[$people['B']->getUid()]);
        $this->assertSame(BranchPalette::ancestor(1, Sex::Unknown), $colors[$people['P']->getUid()]);
        $this->assertSame(BranchPalette::spouse(null), $colors[$people['S']->getUid()]);

        $hourglass = TreeLayout::of(TreeLayout::HOURGLASS, $person, $tree, self::trans());
        $this->assertCount(1, array_filter($hourglass->links, static fn (array $link): bool => 0.0 === $link[0] && 0.0 === $link[2]));
    }
}
