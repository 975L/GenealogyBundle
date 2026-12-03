<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The birthplaces of the ancestors generation after generation, each place gathering the ancestors born there with their generations, in the order the first of them comes
#[RequiresPhpExtension('pdo_sqlite')]
class AncestorPlacesTest extends TestCase
{
    public function testTheBirthplacesOfTheAncestors(): void
    {
        $ancestry = new AncestorPlaces(TestEntityManager::withDemoTree())->of('I1') ?? throw new \LogicException('Nobody found.');

        $this->assertSame([1, 2, 3, 4], array_column($ancestry['generations'], 'generation'));
        $this->assertSame(['Lyon, France', 'Grenoble, France', 'Annecy, France', 'Chambéry, France', 'Thônes, France', 'Vienne, France', 'Faverges, France'], array_map(static fn (array $item): string => $item['place']->getName(), $ancestry['places']));
        $this->assertSame([2, 3, 4], $ancestry['places'][2]['generations']);
        $this->assertCount(2, $ancestry['places'][5]['ancestors']);
        $this->assertSame(1921, $ancestry['generations'][2]['ancestors'][0]['year']);
        $this->assertSame(2, $ancestry['generations'][1]['tone']);
    }

    // The preview of the map: a dot per located place, the closest generation drawn last, each ancestor joined to their child, all within the square
    public function testTheSketchOfTheMap(): void
    {
        $sketch = AncestorPlaces::sketch(new AncestorPlaces(TestEntityManager::withDemoTree())->of('I1') ?? throw new \LogicException('Nobody found.'), 400);

        $this->assertCount(7, $sketch['dots']);
        $this->assertSame(AncestorPlaces::color(1), $sketch['dots'][6]['color']);
        $this->assertCount(10, $sketch['lines']);
        foreach ($sketch['dots'] as $dot) {
            $this->assertTrue($dot['x'] >= 0 && $dot['x'] <= 400 && $dot['y'] >= 0 && $dot['y'] <= 400);
        }
        $this->assertSame([], AncestorPlaces::sketch(['generations' => [], 'places' => []], 400)['dots']);
    }

    // The generations take the colours in turn, beyond the last one starting again
    public function testTheColourOfAGeneration(): void
    {
        $this->assertSame(AncestorPlaces::COLORS[0], AncestorPlaces::color(1));
        $this->assertSame(AncestorPlaces::COLORS[0], AncestorPlaces::color(\count(AncestorPlaces::COLORS) + 1));
        $this->assertSame(1, AncestorPlaces::tone(\count(AncestorPlaces::COLORS) + 1));
    }

    // The titles take the colours of the markers: the stylesheet holds the same list
    public function testTheStylesheetHoldsTheSameColours(): void
    {
        preg_match('/\$genealogy-generations: ([^;]+);/', (string) file_get_contents(\dirname(__DIR__, 2) . '/sass/_people.scss'), $match);

        $this->assertSame(AncestorPlaces::COLORS, explode(', ', $match[1] ?? ''));
    }

    public function testAPersonWithoutAncestorsHoldsTheirOwnPlaceAlone(): void
    {
        $ancestry = new AncestorPlaces(TestEntityManager::withDemoTree())->of('I2') ?? throw new \LogicException('Nobody found.');

        $this->assertCount(1, $ancestry['generations']);
        $this->assertSame(['Nantes, France'], array_map(static fn (array $item): string => $item['place']->getName(), $ancestry['places']));
    }

    public function testNobodyForAnUnknownId(): void
    {
        $this->assertNull(new AncestorPlaces(TestEntityManager::withDemoTree())->of('I999'));
    }
}
