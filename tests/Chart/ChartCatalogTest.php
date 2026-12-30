<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Chart;

use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The charts worth drawing for a person: the ancestors with parents, the descendants with children, the hourglass with both, and nothing for someone the tree does not hold
#[RequiresPhpExtension('pdo_sqlite')]
class ChartCatalogTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    private function catalog(): ChartCatalog
    {
        return new ChartCatalog(TestTwig::wheelPdf(), TestTwig::treePdf($this->entityManager), $this->entityManager, new TagAwareAdapter(new ArrayAdapter()));
    }

    private function person(string $xref): Person
    {
        return $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? new Person($xref);
    }

    public function testParentsAndChildrenShowEveryChart(): void
    {
        $charts = $this->catalog()->of($this->person('I1'));

        $this->assertSame(['garde', 'roue', 'ascendants', 'descendants', 'sablier', 'implexes'], array_keys($charts));
        $this->assertNotContains(null, $charts);
        $this->assertFalse($charts['implexes']);
    }

    public function testParentsOnlyLeaveTheDescendantsOut(): void
    {
        $catalog = $this->catalog();
        $person = $this->person('I3');

        $this->assertTrue($catalog->shown($person, 'ascendants'));
        $this->assertFalse($catalog->shown($person, 'descendants'));
        $this->assertFalse($catalog->shown($person, 'sablier'));
        $this->assertFalse($catalog->needsSheets($person, 'descendants'));
    }

    public function testChildrenOnlyLeaveTheAncestorsOut(): void
    {
        $catalog = $this->catalog();
        $person = $this->person('I12');

        $this->assertTrue($catalog->shown($person, 'descendants'));
        $this->assertFalse($catalog->shown($person, 'ascendants'));
        $this->assertFalse($catalog->shown($person, 'sablier'));
        $this->assertTrue($catalog->shown($person, 'roue'));
        $this->assertFalse($catalog->shown($person, 'implexes'));
    }

    // An id of the file holding a character a cache key refuses does not break the charts of the person
    public function testAnIdNoCacheKeyAcceptsIsRead(): void
    {
        $this->entityManager->getConnection()->executeStatement("UPDATE genealogy_person SET xref = 'I1:{a}' WHERE xref = 'I1'");
        $this->entityManager->clear();

        $this->assertTrue($this->catalog()->shown($this->person('I1:{a}'), 'roue'));
    }

    public function testSomeoneUnknownHasNoChart(): void
    {
        $catalog = $this->catalog();
        $person = new Person('I999');

        $this->assertSame([], $catalog->of($person));
        $this->assertFalse($catalog->shown($person, 'roue'));
        $this->assertFalse($catalog->needsSheets($person, 'roue'));
    }
}
