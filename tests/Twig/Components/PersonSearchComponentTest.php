<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig\Components;

use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Twig\Components\PersonSearchComponent;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// The people proposed from three characters on, ten at most, to a member only
#[RequiresPhpExtension('pdo_sqlite')]
class PersonSearchComponentTest extends TestCase
{
    public function testThePeopleAreProposedFromThreeCharacters(): void
    {
        $component = $this->component(true);

        $component->query = 'ma';
        $this->assertNull($component->getPeople());
        $component->query = 'mar';
        $this->assertNotEmpty($component->getPeople());
        $this->assertLessThanOrEqual(PersonSearchComponent::LIMIT, \count($component->getPeople() ?? []));
    }

    public function testAVisitorNotSignedInIsProposedNobody(): void
    {
        $component = $this->component(false);
        $component->query = 'martin';

        $this->assertSame([], $component->getPeople());
    }

    // Each search placed on a page has a field id of its own
    public function testEachComponentHasAFieldIdOfItsOwn(): void
    {
        $first = $this->component(true);
        $first->mount();
        $second = $this->component(true);
        $second->mount();

        $this->assertStringStartsWith('genealogy-person-search-', $first->fieldId);
        $this->assertNotSame($first->fieldId, $second->fieldId);
    }

    private function component(bool $member): PersonSearchComponent
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($member);

        return new PersonSearchComponent(new PersonSearch(TestEntityManager::withDemoTree()), $authorizationChecker);
    }
}
