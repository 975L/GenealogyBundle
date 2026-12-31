<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Mcp\LineageMcpProvider;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeStatistics;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The kinship of two people, the unions of relatives, the implexes and the birthplaces of the ancestors and the figures of the tree read by an agent as members read their pages, people given by their id
#[RequiresPhpExtension('pdo_sqlite')]
class LineageMcpProviderTest extends TestCase
{
    use KinshipTreeTrait;
    use RefusingGuardTrait;

    private EntityManager $entityManager;

    private TagAwareAdapter $cache;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
        $this->cache = new TagAwareAdapter(new ArrayAdapter());
    }

    private function provider(?McpGuard $guard = null): LineageMcpProvider
    {
        return new LineageMcpProvider($this->entityManager, new Kinship($this->entityManager), new Implexes($this->entityManager), new AncestorPlaces($this->entityManager), new AncestorImplexes($this->entityManager), new TreeStatistics($this->entityManager, $this->cache), $guard ?? $this->createStub(McpGuard::class), $this->cache);
    }

    public function testTheKinshipOfTwoPeople(): void
    {
        $kinship = $this->provider()->kinshipOf('I5', 'I3');

        $this->assertSame('uncle', $kinship['relation']);
        $this->assertSame(['uid' => TestEntityManager::uidOf($this->entityManager, 'I5'), 'xref' => 'I5', 'name' => 'Julie MARTIN'], $kinship['person']);
        $this->assertSame(3, $kinship['civil_degree']);
        $this->assertSame(['I6', 'I7'], array_column($kinship['common_ancestors'], 'xref'));
        $this->assertSame(['I3', 'I1'], array_column($kinship['other_line'], 'xref'));
        $this->assertSame(['generations' => 4], array_intersect_key($this->provider()->kinshipOf('I12', 'I4'), ['generations' => 0]));
    }

    // The namesakes told by id and name, with what each is to the person
    public function testTheHomonymsOfAPerson(): void
    {
        $this->entityManager->persist(new Person('I777')->setName('Zoe Julie', 'Martin'));
        $this->entityManager->flush();
        $homonyms = $this->provider()->homonymsOf('I5');

        $this->assertSame('I5', $homonyms['person']['xref']);
        $this->assertSame(['I777'], array_column($homonyms['names'], 'xref'));
        $this->assertSame(['none'], array_column($homonyms['names'], 'relation'));
        $this->assertSame([0], array_column($homonyms['names'], 'removed'));
        $this->assertSame([], $homonyms['ancestors']);
    }

    public function testSomeoneUnknownHasNoKinship(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->kinshipOf('I1', 'I999');
    }

    public function testTheUnionsOfRelatives(): void
    {
        $this->entityManager = $this->kinshipTree();
        $implexes = $this->provider()->implexesOf();

        $this->assertSame(['F6', 'F8'], array_column($implexes, 'union'));
        $this->assertSame(['uid' => TestEntityManager::uidOf($this->entityManager, 'I15'), 'xref' => 'I15', 'name' => 'Item FIFTEEN'], $implexes[1]['other']);
        $this->assertTrue($implexes[1]['half']);
        $this->assertSame(['I1'], array_column($implexes[1]['common_ancestors'], 'xref'));
    }

    // The unions of relatives kept until the next import, the tree read again after it
    public function testTheUnionsOfRelativesAreKeptUntilTheNextImport(): void
    {
        $this->entityManager = $this->kinshipTree();
        $implexes = $this->provider()->implexesOf();
        $this->entityManager = TestEntityManager::withDemoTree();

        $this->assertSame($implexes, $this->provider()->implexesOf());
        new TreeCacheInvalidator($this->cache)->invalidate();
        $this->assertSame([], $this->provider()->implexesOf());
    }

    public function testTheBirthplacesOfTheAncestors(): void
    {
        $ancestry = $this->provider()->placesOf('I1');

        $this->assertSame(['sosa' => 2, 'uid' => TestEntityManager::uidOf($this->entityManager, 'I6'), 'xref' => 'I6', 'name' => 'Paul MARTIN', 'year' => 1952, 'place' => ['name' => 'Grenoble, France', 'latitude' => 45.1885, 'longitude' => 5.7245]], $ancestry['generations'][1]['ancestors'][0]);
        $this->assertSame(['name' => 'Annecy, France', 'latitude' => 45.8992, 'longitude' => 6.1294, 'generations' => [2, 3, 4], 'ancestors' => 3], $ancestry['places'][2]);
    }

    // A couple related by two branches: the further tie given beside the closest, with its own ancestors and lines
    public function testTheFurtherTiesOfACouple(): void
    {
        $this->entityManager = $this->kinshipTree('double-cousins.ged');
        $ties = $this->provider()->implexesOfAncestors('I1')['unions'][1]['other_ties'];

        $this->assertCount(1, $ties);
        $this->assertSame(['I16', 'I17'], array_column($ties[0]['common_ancestors'], 'xref'));
        $this->assertSame(['I6', 'I9', 'I14'], array_column($ties[0]['person_line'], 'xref'));
        $this->assertSame(['I7', 'I10', 'I15'], array_column($ties[0]['other_line'], 'xref'));
    }

    // The implexes of the ancestors, the ancestor reached twice by id and name with their Sosa numbers
    public function testTheImplexesOfTheAncestors(): void
    {
        $this->entityManager = $this->kinshipTree('full-cousins.ged');
        $implexes = $this->provider()->implexesOfAncestors('I8');

        $this->assertSame(['uid' => TestEntityManager::uidOf($this->entityManager, 'I8'), 'xref' => 'I8', 'name' => 'Item EIGHT'], $implexes['person']);
        $this->assertSame(['uid' => TestEntityManager::uidOf($this->entityManager, 'I2'), 'xref' => 'I2', 'name' => 'Item TWO', 'generation' => 3, 'sosa' => [5, 7]], $implexes['repeats'][0]);
        $this->assertSame(25.0, $implexes['generations'][2]['implex']);
        $this->assertSame(14.3, $implexes['implex']);
        $this->assertSame('I8', $implexes['unions'][0]['child']['xref']);
        $this->assertSame('half_sibling', $implexes['unions'][0]['relation']);
        $this->assertSame(['I6', 'I4'], [$implexes['unions'][0]['person']['xref'], $implexes['unions'][0]['other']['xref']]);
        $this->assertSame(['I2'], array_column($implexes['unions'][0]['common_ancestors'], 'xref'));
        $this->assertSame([], $implexes['unions'][0]['other_ties']);
        $this->expectException(ToolCallException::class);
        $this->provider()->implexesOfAncestors('I999');
    }

    public function testTheFiguresOfTheTree(): void
    {
        $statistics = $this->provider()->statistics();

        $this->assertSame(15, $statistics['people']);
        $this->assertSame(['uid' => TestEntityManager::uidOf($this->entityManager, 'I9'), 'xref' => 'I9', 'name' => 'Marie ROUX', 'age' => 85], $statistics['longestLives'][0]);
    }

    // The id a tool answers with leads back to the same person after an import that renumbered the file and gave that id to someone else
    public function testAnIdAnsweredLeadsBackToItsPersonOnceRenumbered(): void
    {
        [$first, $second] = [TestEntityManager::person($this->entityManager, 'I1'), TestEntityManager::person($this->entityManager, 'I8')];
        $first->setXref('I808');
        $second->setXref('I1');
        $this->entityManager->flush();

        $identity = ['uid' => $first->getUid(), 'xref' => 'I1', 'name' => $first->getFullName()];
        $this->assertSame($identity, $this->provider()->placesOf('I1')['person']);
        $this->assertSame($identity, $this->provider()->implexesOfAncestors('I1')['person']);
        $this->assertSame($identity, $this->provider()->kinshipOf('I1', 'I3')['person']);
    }

    public function testOnlyAnEditorReadsThem(): void
    {
        $this->provider($this->refusingGuard())->statistics();
    }
}
