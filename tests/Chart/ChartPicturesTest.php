<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// The pictures standing for the documents of a person, shown by a page as by a mobile application
class ChartPicturesTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../public/images/charts/';

    // Light, hidden from screen readers and in one format, drawn with shapes only: no name written, nothing a mobile renderer leaves out
    #[DataProvider('pictures')]
    public function testAPictureIsLightAndMadeOfShapes(string $name): void
    {
        $file = self::FOLDER . $name . '.svg';
        $this->assertFileExists($file);
        $this->assertLessThan(10_000, filesize($file));

        $document = new \DOMDocument();
        $this->assertTrue($document->load($file));
        $this->assertSame('0 0 400 300', $document->documentElement?->getAttribute('viewBox'));
        $this->assertSame('true', $document->documentElement->getAttribute('aria-hidden'));
        $tags = array_map(static fn (\DOMElement $element): string => $element->tagName, iterator_to_array($document->getElementsByTagName('*'), false));
        $this->assertSame([], array_values(array_diff($tags, ['svg', 'g', 'rect', 'path', 'circle', 'line'])));
    }

    // Every picture the sheet of a person names
    /** @return iterable<string, array{string}> */
    public static function pictures(): iterable
    {
        foreach (['arbre', 'ascendants', 'ascendants-a4', 'carte', 'descendants', 'descendants-a4', 'garde', 'implexes', 'roue', 'roue-a4', 'sablier', 'sablier-a4'] as $name) {
            yield $name => [$name];
        }
    }
}
