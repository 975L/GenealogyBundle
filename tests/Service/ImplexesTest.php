<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The unions of spouses already related by blood: first cousins and half first cousins married, in the order of the file for the same degree; a union of strangers, or unknown, is none
#[RequiresPhpExtension('pdo_sqlite')]
class ImplexesTest extends TestCase
{
    use KinshipTreeTrait;

    private Implexes $implexes;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree();
        $this->implexes = new Implexes($this->entityManager);
    }

    public function testTheUnionsOfRelatives(): void
    {
        $implexes = $this->implexes->all();

        $this->assertSame(['F6', 'F8'], array_map(static fn (array $implex): string => $implex['family']->getXref(), $implexes));
        $this->assertSame(['cousin_1', 'cousin_1'], array_map(static fn (array $implex): string => $implex['kinship']['relation'], $implexes));
        $this->assertSame([false, true], array_map(static fn (array $implex): bool => $implex['kinship']['half'], $implexes));
        $this->assertSame('I8', $implexes[0]['kinship']['person']->getXref());
    }

    public function testOneUnionByItsId(): void
    {
        $this->assertSame(4, $this->implexes->of('F8')['kinship']['degree'] ?? null);
        $this->assertNull($this->implexes->of('F5'));
        $this->assertNull($this->implexes->of('F999'));
    }

    // The tree read once for every union a page draws, read again once the request is over
    public function testTheTreeIsReadOncePerRequest(): void
    {
        $this->implexes->all();
        $this->entityManager->createQuery('UPDATE ' . Family::class . " f SET f.xref = 'F80' WHERE f.xref = 'F8'")->execute();

        $this->assertNotNull($this->implexes->of('F8'));
        $this->implexes->reset();
        $this->entityManager->clear();
        $this->assertNull($this->implexes->of('F8'));
        $this->assertNotNull($this->implexes->of('F80'));
    }
}
