<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Templates;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Twig\Environment;

// The members' pages rendered for real on the demo tree, with the site's layout reduced to its content block: a template naming a missing variable, route argument or translation fails here rather than on a member's screen
#[RequiresPhpExtension('pdo_sqlite')]
class MembersPagesTest extends TestCase
{
    private EntityManager $entityManager;

    private Environment $twig;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();

        $this->twig = TestTwig::create();
    }

    private function person(string $xref): Person
    {
        return TestEntityManager::person($this->entityManager, $xref);
    }

    public function testAPersonSheet(): void
    {
        $person = $this->person('I8');
        $person->replaceMedia([new Media('O1')->setPath('Photos/item-1.jpg')->setTitle('Item 1'), new Media('O2')->setPath('')->setTitle('Item 2')]);
        $fact = new Fact()->setDate(new \DateTimeImmutable('2026-01-31'))->setPerson('Henri MARTIN')->setXref('I8')->setContent('Built the family table');
        $person->getEvents()->first()?->setAddress('1 Main street, 00001');
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager, new MockClock())->of($person), 'facts' => [$fact]]);

        $this->assertStringContainsString('1921 – 1999', $html);
        $this->assertStringContainsString('3 avril 1921', $html);
        $this->assertStringContainsString('Grenoble, France', $html);
        $this->assertStringContainsString('Opened his own workshop after the war', $html);
        $this->assertStringContainsString('href="/genealogy_person/I12"', $html);
        $this->assertStringContainsString('href="/genealogy_chart_wheel/I8"', $html);
        $this->assertStringContainsString('Petits-enfants', $html);
        $this->assertStringContainsString('href="/genealogy_book/I8"', $html);
        $this->assertStringContainsString('href="/genealogy_media_file/Photos/item-1.jpg"', $html);
        $this->assertStringContainsString('Item 1', $html);
        $this->assertStringContainsString('Item 2', $html);
        $this->assertStringNotContainsString('href="/genealogy_media_file/"', $html);
        $this->assertStringContainsString('Built the family table', $html);
        $this->assertStringContainsString('action="/genealogy_claim/"', $html);
        $this->assertStringContainsString('value="token-genealogy_claim"', $html);
        $this->assertStringContainsString('Me rattacher à cette fiche', $html);
        $this->assertStringContainsString('1 Main street, 00001', $html);
    }

    public function testMyFamily(): void
    {
        $person = $this->person('I1');
        $familyCircle = new FamilyCircle($this->entityManager, new MockClock('2026-11-30'));
        $html = $this->twig->render('@c975LGenealogy/family/my_family.html.twig', ['person' => $person, 'circle' => $familyCircle->of($person), 'birthdays' => $familyCircle->birthdays($person), 'stories' => [['fact' => new Fact()->setContent('Built the family table'), 'ancestor' => $this->person('I8'), 'number' => 4, 'generation' => 3]]]);

        $this->assertStringContainsString('Louis MARTIN', $html);
        $this->assertStringContainsString('30 novembre', $html);
        $this->assertStringContainsString('42 ans', $html);
        $this->assertStringContainsString('Union avec', $html);
        $this->assertStringContainsString('href="/genealogy_book/I1"', $html);
        $this->assertStringContainsString('votre ancêtre, 3e génération', $html);
        $this->assertStringContainsString('Built the family table', $html);

        $unlinked = $this->twig->render('@c975LGenealogy/family/unlinked.html.twig', ['query' => 'martin', 'people' => [$this->person('I8')]]);
        $this->assertStringContainsString('Qui êtes-vous ?', $unlinked);
        $this->assertStringContainsString('action="/genealogy_claim/"', $unlinked);
        $this->assertStringContainsString('value="I8"', $unlinked);
        $this->assertStringContainsString('value="token-genealogy_claim"', $unlinked);
        $this->assertStringContainsString('administrateur', $unlinked);
    }

    public function testTheSearch(): void
    {
        $html = $this->twig->render('@c975LGenealogy/search/search.html.twig', ['query' => 'martin', 'people' => new PersonSearch($this->entityManager)->search('martin', 2), 'limit' => 2]);

        $this->assertStringContainsString('Personnes trouvées (2)', $html);
        $this->assertStringContainsString('href="/genealogy_person/', $html);
        $this->assertStringContainsString('précisez la recherche', $html);
        $this->assertStringContainsString('Personne ne correspond', $this->twig->render('@c975LGenealogy/search/search.html.twig', ['query' => 'nobody', 'people' => [], 'limit' => 2]));
    }
}
