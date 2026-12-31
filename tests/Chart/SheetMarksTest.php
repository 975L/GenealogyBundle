<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\SheetGrid;
use c975L\GenealogyBundle\Chart\SheetMarks;
use c975L\GenealogyBundle\Chart\WheelText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SheetMarksTest extends TestCase
{
    // A text and whether its sheet, printed before fonts were embedded, is still good
    /** @return iterable<string, array{string, bool}> */
    public static function texts(): iterable
    {
        yield 'western letters' => ['Élodie', true];
        yield 'polish letters' => ['Łódź', false];
        yield 'a narrow space' => ["a\u{202F}b", false];
    }

    // Only the sheets printed with question marks are told as changed, those in Helvetica keeping their fingerprint
    #[DataProvider('texts')]
    public function testOnlyQuestionMarksArePrintedAgain(string $text, bool $kept): void
    {
        $grid = new SheetGrid(100, 100, 100, 100, 0, 0, [0], [0]);
        $marks = new SheetMarks();
        $marks->text(new WheelText($text, 50, 50, 5, 0, false));
        $former = new SheetMarks();
        $former->box(\sprintf('text %s 50.000 50.000 5.000 0.000 0', $text), 40, 40, 60, 60);

        $this->assertSame($kept, $former->sheets($grid) === $marks->sheets($grid));
    }
}
