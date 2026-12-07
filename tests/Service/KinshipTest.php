<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The tie between two people named through their closest common ancestors: a direct line, siblings and half-siblings, uncles and nephews, cousins and their generations apart, half cousins through one ancestor only, a couple of cousins whose child reaches its ancestors twice, spouses and people unrelated
#[RequiresPhpExtension('pdo_sqlite')]
class KinshipTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree();
    }

    /** @return iterable<string, array{string, string, string, array<string, int>, ?int, int}> */
    public static function ties(): iterable
    {
        yield 'father' => ['I1', 'I3', 'parent', [], 1, 0];
        yield 'great-grandfather' => ['I1', 'I12', 'great_grandparent', [], 3, 0];
        yield 'grandchild' => ['I8', 'I1', 'grandchild', [], 2, 0];
        yield 'brother' => ['I3', 'I4', 'sibling', [], 2, 0];
        yield 'half-brother' => ['I6', 'I3', 'half_sibling', [], 2, 0];
        yield 'aunt' => ['I4', 'I8', 'uncle', [], 3, 0];
        yield 'grandniece' => ['I12', 'I4', 'grand_nephew', [], 4, 0];
        yield 'first cousins' => ['I10', 'I8', 'cousin_1', [], 4, 0];
        yield 'first cousin once removed' => ['I12', 'I10', 'cousin_1', [], 5, 1];
        yield 'the closest of two ties' => ['I3', 'I14', 'grandparent', [], 2, 0];
        yield 'spouses' => ['I11', 'I8', 'spouse', [], null, 0];
        yield 'unrelated' => ['I13', 'I1', 'none', [], null, 0];
        yield 'oneself' => ['I1', 'I1', 'self', [], null, 0];
    }

    /** @param array<string, int> $parameters */
    #[DataProvider('ties')]
    public function testTheTie(string $xref, string $other, string $relation, array $parameters, ?int $degree, int $removed): void
    {
        $kinship = $this->kinship()->of($xref, $other) ?? throw new \LogicException('Nobody found.');

        $this->assertSame($relation, $kinship['relation']);
        $this->assertSame($parameters, $kinship['parameters']);
        $this->assertSame($degree, $kinship['degree']);
        $this->assertSame($removed, $kinship['removed']);
    }

    public function testTheCommonCoupleAndTheTwoLines(): void
    {
        $kinship = $this->kinship()->of('I10', 'I8') ?? throw new \LogicException('Nobody found.');

        $this->assertSame(['I1', 'I2'], self::xrefs($kinship['ancestors']));
        $this->assertSame(['I10', 'I4'], self::xrefs($kinship['personLine']));
        $this->assertSame(['I8', 'I3'], self::xrefs($kinship['otherLine']));
    }

    public function testASingleCommonParentForHalfSiblings(): void
    {
        $kinship = $this->kinship()->of('I6', 'I3') ?? throw new \LogicException('Nobody found.');

        $this->assertSame(['I1'], self::xrefs($kinship['ancestors']));
    }

    // Through one ancestor of two unions: half-siblings and half first cousins, never full siblings or the cousins of a couple
    public function testATieThroughOneAncestorIsHalf(): void
    {
        $halfCousins = $this->kinship()->of('I8', 'I15') ?? throw new \LogicException('Nobody found.');

        $this->assertSame('cousin_1', $halfCousins['relation']);
        $this->assertTrue($halfCousins['half']);
        $this->assertSame(['I1'], self::xrefs($halfCousins['ancestors']));
        $this->assertTrue($this->kinship()->of('I6', 'I3')['half'] ?? null);
        $this->assertFalse($this->kinship()->of('I3', 'I4')['half'] ?? null);
        $this->assertFalse($this->kinship()->of('I10', 'I8')['half'] ?? null);
        $this->assertFalse($this->kinship()->of('I1', 'I12')['half'] ?? null);
    }

    // First cousins through two full siblings stay full, both common parents named, even when a half-sibling of one heads another line to one of them
    public function testFullCousinsReachedTwiceByOneAncestorAreNotHalf(): void
    {
        $this->entityManager = $this->kinshipTree('full-cousins.ged');
        $kinship = $this->kinship()->of('I7', 'I8') ?? throw new \LogicException('Nobody found.');

        $this->assertSame('cousin_1', $kinship['relation']);
        $this->assertFalse($kinship['half']);
        $this->assertSame(['I1', 'I2'], self::xrefs($kinship['ancestors']));
        $this->assertSame(['I8', 'I4'], self::xrefs($kinship['otherLine']));
    }

    public function testAnAncestorHasNoLineOfTheirOwn(): void
    {
        $kinship = $this->kinship()->of('I1', 'I12') ?? throw new \LogicException('Nobody found.');

        $this->assertSame(['I1'], self::xrefs($kinship['ancestors']));
        $this->assertSame([], $kinship['personLine']);
        $this->assertSame(['I12', 'I8', 'I3'], self::xrefs($kinship['otherLine']));
    }

    public function testFarTiesAreNamedByTheirFigures(): void
    {
        $this->assertSame(['ancestor', ['%generations%' => 4]], Kinship::name(0, 4, false));
        $this->assertSame(['descendant', ['%generations%' => 5]], Kinship::name(5, 0, false));
        $this->assertSame(['great_grand_uncle', []], Kinship::name(1, 4, false));
        $this->assertSame(['sibling_of_ancestor', ['%generations%' => 4]], Kinship::name(1, 5, false));
        $this->assertSame(['descendant_of_sibling', ['%generations%' => 4]], Kinship::name(5, 1, false));
        $this->assertSame(['cousin_2', []], Kinship::name(3, 4, false));
        $this->assertSame(['cousin', ['%degree%' => 3]], Kinship::name(4, 6, false));
    }

    // The tree read once for every tie a page asks, read again once the request is over
    public function testTheTreeIsReadOncePerRequest(): void
    {
        $kinship = $this->kinship();
        $kinship->of('I1', 'I3');
        $this->entityManager->createQuery('UPDATE ' . Person::class . " p SET p.xref = 'I30' WHERE p.xref = 'I3'")->execute();

        $this->assertNotNull($kinship->of('I1', 'I3'));
        $kinship->reset();
        $this->entityManager->clear();
        $this->assertNull($kinship->of('I1', 'I3'));
        $this->assertSame('parent', $kinship->of('I1', 'I30')['relation'] ?? null);
    }

    public function testNobodyForAnUnknownId(): void
    {
        $this->assertNull($this->kinship()->of('I1', 'I999'));
    }

    private function kinship(): Kinship
    {
        return new Kinship($this->entityManager);
    }

    /**
     * @param list<Person> $people
     *
     * @return list<string>
     */
    private static function xrefs(array $people): array
    {
        return array_map(static fn (Person $person): string => $person->getXref(), $people);
    }
}
