<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use PHPUnit\Framework\Assert;

// The drawing instructions of a PDF read back, every compressed stream inflated in place
final class PdfText
{
    // The PDF with its FlateDecode streams replaced by their content
    public static function of(string $pdf): string
    {
        $text = '';
        $offset = 0;
        while (1 === preg_match('/\/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $match, \PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1] + \strlen($match[0][0]);
            $text .= substr($pdf, $offset, $start - $offset) . gzuncompress(substr($pdf, $start, (int) $match[1][0]));
            $offset = $start + (int) $match[1][0];
        }

        return $text . substr($pdf, $offset);
    }

    // The cross-reference stream the file ends on points at every object written in the open, the others packed in the object stream
    public static function assertReadable(string $pdf): void
    {
        Assert::assertStringStartsWith('%PDF-1.5', $pdf);
        Assert::assertStringEndsWith("%%EOF\n", $pdf);
        Assert::assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $match));
        Assert::assertSame(1, preg_match('/^\d+ 0 obj\n<< \/Type \/XRef .*\/Length (\d+) >>\nstream\n/', substr($pdf, (int) $match[1]), $xref));
        $rows = str_split((string) gzuncompress(substr($pdf, (int) $match[1] + \strlen($xref[0]), (int) $xref[1])), 7);
        foreach ($rows as $id => $row) {
            $entry = unpack('Ctype/Noffset/nindex', $row);
            if (1 === $entry['type']) {
                Assert::assertStringStartsWith($id . ' 0 obj', substr($pdf, $entry['offset'], 12));
            }
        }
        Assert::assertGreaterThan(2, \count($rows));
    }
}
