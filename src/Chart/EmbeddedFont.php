<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use Composer\InstalledVersions;
use FontLib\BinaryStream;
use FontLib\Font;
use FontLib\TrueType\File;
use Symfony\Component\Filesystem\Filesystem;

// DejaVu Sans cut down to the letters a PDF uses, embedded when a text holds a letter the standard Helvetica lacks, such as those of Polish
final readonly class EmbeddedFont
{
    private const string FOLDER = '/lib/fonts/';

    // Written in place of a letter DejaVu Sans lacks too
    private const string UNKNOWN = '?';

    // A ToUnicode table holds this many letters a block at most
    private const int BLOCK = 100;

    /**
     * @param array<int, int>   $glyphs the glyph of each letter, by its code point
     * @param array<int, float> $widths the advance width of each glyph, in thousandths of an em
     * @param list<float>       $box    left, bottom, right, top, ascent and descent of the letters
     */
    private function __construct(
        private string $name,
        private string $data,
        private array $glyphs,
        private array $widths,
        private array $box,
    ) {
    }

    // Whether a text holds a letter Helvetica lacks in the Windows-1252 encoding of the standard fonts
    public static function isNeededBy(string $text): bool
    {
        return $text !== mb_convert_encoding((string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252');
    }

    // The font holding the letters of a text only, read from the files Dompdf ships
    public static function of(string $text, bool $bold): self
    {
        $name = $bold ? 'DejaVuSans-Bold' : 'DejaVuSans';
        $font = self::load(InstalledVersions::getInstallPath('dompdf/dompdf') . self::FOLDER . $name . '.ttf');
        $codes = array_values(array_unique(array_map(mb_ord(...), mb_str_split($text . self::UNKNOWN . ' '))));
        sort($codes);
        $font->setSubset($codes);
        $font->reduce();

        $filesystem = new Filesystem();
        $file = $filesystem->tempnam(sys_get_temp_dir(), 'font-');
        try {
            $font->open($file, BinaryStream::modeReadWrite);
            $font->encode(['OS/2']);
            $font->close();

            return self::read($name, $file, $codes);
        } finally {
            $filesystem->remove($file);
        }
    }

    // A text as the glyph numbers of the font, in hexadecimal
    public function encode(string $text): string
    {
        return implode('', array_map(static fn (int $glyph): string => \sprintf('%04X', $glyph), $this->glyphs($text)));
    }

    // The natural width of a text at a font size, in the unit of that size
    public function textWidth(string $text, float $size): float
    {
        return array_sum(array_map(fn (int $glyph): float => $this->widths[$glyph], $this->glyphs($text))) / 1000 * $size;
    }

    // The entries of its descriptor, the font file being the object given
    public function descriptor(int $fileId): string
    {
        return \sprintf('<< /Type /FontDescriptor /FontName /%s /Flags 4 /FontBBox [%d %d %d %d] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight 729 /StemV 80 /FontFile2 %d 0 R >>', $this->tagged(), ...[...$this->box, $fileId]);
    }

    // The composite font reading two bytes a glyph, its descriptor and its table of letters being the objects given
    public function dictionary(int $descriptorId, int $unicodeId): string
    {
        $widths = implode(' ', array_map(static fn (int $glyph, float $width): string => \sprintf('%d [%d]', $glyph, round($width)), array_keys($this->widths), $this->widths));

        return \sprintf(
            '<< /Type /Font /Subtype /Type0 /BaseFont /%1$s /Encoding /Identity-H /ToUnicode %2$d 0 R /DescendantFonts [<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%1$s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %3$d 0 R /CIDToGIDMap /Identity /DW 600 /W [%4$s] >>] >>',
            $this->tagged(),
            $unicodeId,
            $descriptorId,
            $widths
        );
    }

    // The letter behind each glyph, so that the text of the PDF is still searched and copied
    public function unicode(): string
    {
        $blocks = '';
        foreach (array_chunk($this->glyphs, self::BLOCK, true) as $letters) {
            $blocks .= \count($letters) . " beginbfchar\n";
            foreach ($letters as $code => $glyph) {
                $blocks .= \sprintf("<%04X> <%04X>\n", $glyph, $code);
            }
            $blocks .= "endbfchar\n";
        }

        return "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n"
            . $blocks . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
    }

    // The font file itself
    public function data(): string
    {
        return $this->data;
    }

    // The reduced font read again, for its new glyph numbers and their widths
    /** @param list<int> $codes */
    private static function read(string $name, string $file, array $codes): self
    {
        $font = self::load($file);
        $map = $font->getUnicodeCharMap();
        $metrics = $font->getData('hmtx');
        $glyphs = [];
        $widths = [];
        foreach ($codes as $code) {
            $glyph = (int) ($map[$code] ?? 0);
            if ($glyph > 0) {
                $glyphs[$code] = $glyph;
                $widths[$glyph] = (float) $font->normalizeFUnit($metrics[$glyph][0]);
            }
        }
        ksort($widths);
        [$head, $lines] = [$font->getData('head'), $font->getData('hhea')];
        $box = array_map(static fn (int $unit): float => (float) $font->normalizeFUnit($unit), [$head['xMin'], $head['yMin'], $head['xMax'], $head['yMax'], $lines['ascent'], $lines['descent']]);
        $font->close();

        return new self($name, (string) file_get_contents($file), $glyphs, $widths, $box);
    }

    // A font file opened and parsed
    private static function load(string $file): File
    {
        $font = Font::load($file) ?? throw new \RuntimeException(\sprintf('The font "%s" cannot be read.', $file));
        $font->parse();

        return $font;
    }

    // The glyph of each letter of a text, the question mark's for a letter the font lacks
    /** @return list<int> */
    private function glyphs(string $text): array
    {
        return array_map(fn (string $letter): int => $this->glyphs[mb_ord($letter)] ?? $this->glyphs[mb_ord(self::UNKNOWN)], mb_str_split($text));
    }

    // The name of a font cut down starts with six letters of its own, as the PDF format asks
    private function tagged(): string
    {
        return strtr(substr(hash('sha256', $this->data), 0, 6), '0123456789abcdef', 'ABCDEFGHIJKLMNOP') . '+' . $this->name;
    }
}
