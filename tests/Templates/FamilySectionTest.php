<?php

/*
 * (c) 2027: 975L <contact@975l.com>
 * (c) 2027: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Templates;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class FamilySectionTest extends TestCase
{
    // A union whose other parent is unknown is titled without the "with" that would announce nobody
    public function testAUnionWithoutAKnownSpouseIsNotLeftHanging(): void
    {
        $circle = ['parents' => [], 'grandparents' => [], 'siblings' => [], 'grandchildren' => [], 'unions' => [['spouse' => null, 'family' => new Family('F1')]]];
        $html = TestTwig::create(null, $this->createStub(EntityManagerInterface::class))->render('@c975LGenealogy/person/_family.html.twig', ['circle' => $circle]);

        $this->assertStringContainsString('<h3 class="genealogy-people__title">Union</h3>', $html);
        $this->assertStringNotContainsString('Union avec', $html);
    }
}
