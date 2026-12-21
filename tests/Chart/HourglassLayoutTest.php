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
use c975L\GenealogyBundle\Chart\HourglassLayout;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The hourglass around a person: ancestors in the rows above, spouses beside, descendants below, the person in the middle of their parents, no two boxes of a row overlapping
#[RequiresPhpExtension('pdo_sqlite')]
class HourglassLayoutTest extends TestCase
{
    public function testTheTreeAroundAPerson(): void
    {
        $tree = FamilyTree::load(TestEntityManager::withDemoTree());
        $person = $tree->get('I1') ?? throw new \LogicException();
        $chart = HourglassLayout::of($person, $tree, EventActs::translator(TestTwig::translator()));
        $boxes = [];
        foreach ($chart['boxes'] as $box) {
            $boxes[$box['person']->getXref()] = $box;
        }

        $root = $boxes['I1'];
        $this->assertSame('root', $root['role']);
        $father = $boxes[$person->getFather()?->getXref() ?? ''];
        $mother = $boxes[$person->getMother()?->getXref() ?? ''];
        $this->assertLessThan($root['y'], $father['y']);
        $this->assertSame($root['x'], intdiv($father['x'] + $mother['x'], 2));
        $this->assertContains('spouse', array_column($chart['boxes'], 'role'));
        $this->assertGreaterThan($root['y'], max(array_column(array_filter($chart['boxes'], static fn (array $box): bool => 'descendant' === $box['role']), 'y')));
        $this->assertSame(['Louis', 'MARTIN'], [$root['given'], $root['surname']]);

        $this->assertColours($tree, $person, $boxes);

        // The boxes as wide as the longest dates in full, at the 11px they are written in, with their ticks
        $dates = max(array_map(static fn (array $box): int => mb_strlen(EventActs::lifeSpan($box['person'], EventActs::translator(TestTwig::translator()))), $chart['boxes']));
        $this->assertGreaterThan(10, $dates);
        $this->assertGreaterThanOrEqual($dates * 6 + 20, $chart['boxWidth']);

        // Every box inside the drawing, none overlapping another of its row
        foreach ($chart['boxes'] as $box) {
            $this->assertGreaterThanOrEqual(0, $box['x']);
            $this->assertLessThanOrEqual($chart['width'], $box['x'] + $chart['boxWidth']);
            foreach ($chart['boxes'] as $other) {
                if ($other !== $box && $other['y'] === $box['y']) {
                    $this->assertGreaterThanOrEqual($chart['boxWidth'], abs($other['x'] - $box['x']), $box['person']->getFullName() . ' / ' . $other['person']->getFullName());
                }
            }
        }
        // A line for each child and parent, each spouse, told with the two people it joins
        $joined = array_map(static fn (array $link): string => implode('-', array_map(static fn (Person $person): string => $person->getXref(), $link['people'])), $chart['links']);
        $this->assertSame(array_values(array_unique($joined)), $joined);
        $this->assertCount(\count($chart['boxes']) - 1, $joined);
        $this->assertContains('I1-' . $person->getFather()?->getXref(), $joined);
        $this->assertContains('I1-I3', $joined);
        $this->assertSame(['I1-I2'], array_values(array_filter($joined, static fn (string $link, int $index): bool => $chart['links'][$index]['spouse'], ARRAY_FILTER_USE_BOTH)));

        $this->assertLines($chart);
        $this->assertArrows($chart);
    }

    // The boxes as wide as the longest given names or surname, within bounds, given names too long even for the widest one cut
    public function testTheNamesOnTwoLines(): void
    {
        $tree = FamilyTree::load(TestEntityManager::withDemoTree());
        $person = $tree->get('I1') ?? throw new \LogicException();
        $person->setName('Jean Marie', 'Martin');
        $wider = HourglassLayout::of($person, $tree, EventActs::translator(TestTwig::translator()));
        $this->assertContains('Jean Marie', array_column($wider['boxes'], 'given'));

        $person->setName(str_repeat('Jean-Baptiste ', 6), 'Martin');
        $chart = HourglassLayout::of($person, $tree, EventActs::translator(TestTwig::translator()));
        $root = array_values(array_filter($chart['boxes'], static fn (array $box): bool => 'root' === $box['role']))[0];
        $this->assertSame(200, $chart['boxWidth']);
        $this->assertStringEndsWith('…', $root['given']);
        $this->assertSame('MARTIN', $root['surname']);
    }

    // The colours shared by every chart: the ancestors in their branch, each child in their own hue and their children after them
    /** @param array<string, array{fill: string}> $boxes */
    private function assertColours(FamilyTree $tree, Person $person, array $boxes): void
    {
        $father = $boxes[$person->getFather()?->getXref() ?? ''];
        $children = $tree->children($person);
        $hues = BranchPalette::childHuesOf($children);
        $this->assertSame(BranchPalette::hex(BranchPalette::ancestor(1, $person->getSex())), $boxes[$person->getXref()]['fill']);
        $this->assertSame(BranchPalette::hex(BranchPalette::ancestor(2, Sex::Male)), $father['fill']);
        $this->assertSame(BranchPalette::hex(BranchPalette::descendant($hues[$children[0]->getXref()], 1, $children[0]->getSex())), $boxes[$children[0]->getXref()]['fill']);
        foreach ($tree->children($children[0]) as $grandchild) {
            $this->assertSame(BranchPalette::hex(BranchPalette::descendant($hues[$children[0]->getXref()], 2, $grandchild->getSex())), $boxes[$grandchild->getXref()]['fill']);
        }
    }

    // Everything leads down to the person through the people it is drawn from, a link and a union by the farther of the people they join
    /** @param array{boxes: list<array<string, mixed>>, links: list<array<string, mixed>>, unions: list<array<string, mixed>>} $chart */
    private function assertLines(array $chart): void
    {
        $xrefs = static fn (array $line): array => array_map(static fn (Person $person): string => $person->getXref(), $line);
        foreach ($chart['boxes'] as $box) {
            $this->assertSame($box['person'], $box['line'][0]);
            $this->assertSame('I1', $box['line'][array_key_last($box['line'])]->getXref());
        }
        $descendants = array_filter($chart['boxes'], static fn (array $box): bool => 'descendant' === $box['role']);
        $this->assertNotEmpty($descendants);
        foreach ($descendants as $box) {
            $this->assertContains($box['line'][1], [$box['person']->getFather(), $box['person']->getMother()]);
        }
        foreach ($chart['links'] as $link) {
            $this->assertContains($link['line'][0], $link['people']);
            $this->assertSame('I1', $link['line'][array_key_last($link['line'])]->getXref());
        }
        $this->assertSame(['I2', 'I1'], $xrefs(array_values(array_filter($chart['links'], static fn (array $link): bool => $link['spouse']))[0]['line']));
        foreach ($chart['unions'] as $union) {
            $this->assertSame('I1', $union['line'][array_key_last($union['line'])]->getXref());
        }
    }

    // An arrow wherever the tree goes on: above the farthest ancestors with parents of their own, below the grandchildren with children
    /** @param array{boxes: list<array<string, mixed>>, links: list<array<string, mixed>>, unions: list<array<string, mixed>>} $chart */
    private function assertArrows(array $chart): void
    {
        foreach ($chart['boxes'] as $box) {
            $this->assertFalse($box['up'] && 'descendant' === $box['role']);
            $this->assertFalse($box['down'] && 'descendant' !== $box['role']);
            if ($box['up'] && 'ancestor' === $box['role']) {
                $this->assertSame(min(array_column($chart['boxes'], 'y')), $box['y']);
            }
        }
        $top = array_filter($chart['boxes'], static fn (array $box): bool => $box['y'] === min(array_column($chart['boxes'], 'y')));
        $this->assertSame(array_values(array_map(static fn (array $box): bool => null !== $box['person']->getFather() || null !== $box['person']->getMother(), $top)), array_column($top, 'up'));
    }
}
