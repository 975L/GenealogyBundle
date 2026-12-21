<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The facts the latest first, those of a person, and those of a member's ancestors nearest first
#[RequiresPhpExtension('pdo_sqlite')]
class FactFinderTest extends BookTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['2026-01-01', 'I12', 'item-1'], ['2026-02-01', 'I8', 'item-2'], ['2026-03-01', 'I2', 'item-3'], ['2026-04-01', null, 'item-4']] as [$date, $xref, $content]) {
            $this->entityManager->persist(new Fact()->setDate(new \DateTimeImmutable($date))->setPerson('Someone')->setUid(null === $xref ? null : $this->uid($xref))->setContent($content));
        }
        $this->entityManager->flush();
    }

    public function testTheLatestFirst(): void
    {
        $finder = new FactFinder($this->entityManager);

        $this->assertSame(5, $finder->count());
        $this->assertSame(['item-4', 'item-3'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->latest(2)));
        $this->assertSame(['item-2'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->latest(1, 2)));
    }

    public function testThoseOfAPerson(): void
    {
        $finder = new FactFinder($this->entityManager);
        $tree = FamilyTree::load($this->entityManager);

        $this->assertSame(['item-2'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->of($this->person($tree, 'I8'))));
    }

    // A hidden fact leaves the pages and the sheet, an editor's list keeping it
    public function testAHiddenFactIsLeftOut(): void
    {
        $this->entityManager->getRepository(Fact::class)->findOneBy(['content' => 'item-4'])?->setHidden(true);
        $this->entityManager->persist(new Fact()->setDate(new \DateTimeImmutable('2026-05-01'))->setPerson('Someone')->setUid($this->uid('I8'))->setContent('item-5')->setHidden(true));
        $this->entityManager->flush();
        $finder = new FactFinder($this->entityManager);

        $this->assertSame(['item-3'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->latest(1)));
        $this->assertSame(4, $finder->count());
        $this->assertSame(6, $finder->count(true));
        $this->assertSame(['item-5', 'item-4'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->latest(2, 0, true)));
        $this->assertSame(['item-2'], array_map(static fn (Fact $fact): ?string => $fact->getContent(), $finder->of($this->person(FamilyTree::load($this->entityManager), 'I8'))));
    }
}
