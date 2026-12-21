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
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\PersonReportTargetProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// A sheet reported on by a member as its page finds it: by its id, whole, and only while the tree holds the person
class PersonReportTargetProviderTest extends TestCase
{
    // One kind, open until an administrator closes it
    public function testItOffersSheetsClosedByDefault(): void
    {
        $provider = $this->provider();

        $this->assertSame(['person'], array_keys($provider->getReportTypes()));
        $this->assertTrue($provider->isReportedByDefault('person'));
    }

    // The person's name with their id, and their sheet
    public function testItResolvesAPersonOfTheTree(): void
    {
        $person = new Person('I1')->setName('Item', 'Catalog');
        $target = $this->provider($person)->resolveReportTarget('person', $person->getUid());

        $this->assertNotNull($target);
        $this->assertSame($person->getFullName() . ' (I1)', $target->label);
        $this->assertSame('/personne/' . $person->getUid(), $target->url);
        $this->assertNull($target->where);
    }

    // Another kind, a step, a person the tree no longer holds or a visitor who is no member: nothing to report on
    public function testItResolvesNothingAVisitorMayNotRead(): void
    {
        $person = new Person('I1');

        $this->assertNull($this->provider($person)->resolveReportTarget('book', 'I1'));
        $this->assertNull($this->provider($person)->resolveReportTarget('person', 'I1', 1));
        $this->assertNull($this->provider()->resolveReportTarget('person', 'I1'));
        $this->assertNull($this->provider($person, false)->resolveReportTarget('person', 'I1'));
    }

    // The provider over a tree holding the given person, read by a member or not
    private function provider(?Person $person = null, bool $member = true): PersonReportTargetProvider
    {
        $people = $this->createStub(PersonRepository::class);
        $people->method('findOneByUidOrXref')->willReturn($person);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/personne/' . $parameters['uid']);
        $access = $this->createStub(AuthorizationCheckerInterface::class);
        $access->method('isGranted')->willReturn($member);

        return new PersonReportTargetProvider($people, $urls, $access);
    }
}
