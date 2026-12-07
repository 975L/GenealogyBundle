<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ImplexProofs;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The records proving a union of half first cousins: the two unions of their common ancestor, each birth down both lines, then their own marriage, the scan of a record found given, none otherwise
#[RequiresPhpExtension('pdo_sqlite')]
class ImplexProofsTest extends TestCase
{
    use KinshipTreeTrait;

    public function testEveryLinkInOrder(): void
    {
        $implex = new Implexes($this->kinshipTree())->of('F8') ?? throw new \LogicException('No union found.');
        $trans = static fn (string $key, array $parameters = []): string => $key . ' ' . implode(' ', $parameters);
        $act = static fn (Person | Family $record, string $date): ?string => 'I3' === $record->getXref() ? '/records/item-1' : null;

        $proofs = ImplexProofs::of($implex['family'], $implex['kinship'], $trans, $act);

        $this->assertSame([
            'chart.implex_marriage Item ONE Item TWO',
            'chart.implex_marriage Item ONE Item FIVE',
            'chart.implex_birth_m Item THREE Item ONE Item TWO',
            'chart.implex_birth_m Item EIGHT Item THREE Item SEVEN',
            'chart.implex_birth_m Item SIX Item ONE Item FIVE',
            'chart.implex_birth_f Item FIFTEEN Item SIX Item SIXTEEN',
            'chart.implex_marriage Item EIGHT Item FIFTEEN',
        ], array_column($proofs, 'text'));
        $this->assertSame('/records/item-1', $proofs[2]['url']);
        $this->assertNull($proofs[3]['url']);
    }
}
