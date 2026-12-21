<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Twig\ActExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

// How a citation carrying its scan is named on a sheet: the act alone, its whole reference being on the page of the act
class ActExtensionTest extends TestCase
{
    // The citations and the short name a sheet shows for each
    public static function shortNames(): iterable
    {
        yield 'the act of the page' => [['page' => 'Act 9, Town, register 5Mi0748, views 156-157'], 'Parish register', 'Act 9'];
        yield 'without its address nor dash' => [['page' => 'Act 9 — https://records.example.org/act/9'], 'Parish register', 'Act 9'];
        yield 'the source without a page' => [['page' => null], 'Parish register https://records.example.org', 'Parish register'];
        yield 'nothing to name' => [['page' => ''], null, ''];
    }

    #[DataProvider('shortNames')]
    public function testTheShortNameOfACitation(array $citation, ?string $title, string $expected): void
    {
        $extension = new ActExtension($this->createStub(EventActs::class), $this->createStub(TranslatorInterface::class));

        $this->assertSame($expected, $extension->citationShortName($citation, null === $title ? null : new Source('S1')->setTitle($title)));
    }
}
