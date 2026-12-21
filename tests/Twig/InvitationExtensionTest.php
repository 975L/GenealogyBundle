<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\ConfigBundle\Controller\Management\InvitationCrudController;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\PersonInvitationTarget;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\InvitationExtension;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;

// Who is offered to invite the person of a sheet, and to which screen it leads
#[RequiresPhpExtension('pdo_sqlite')]
class InvitationExtensionTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withTiedMember();
    }

    public function testAnAdministratorInvitesALivingPersonNotTiedYet(): void
    {
        $living = new Person('I100')->setLifeSpan(1990, null, false);

        $this->assertSame(InvitationCrudController::class . '/new?target=genealogy_person&reference=' . $living->getUid(), $this->extension('ROLE_ADMIN')->url($living));
        $this->assertNull($this->extension('ROLE_USER')->url($living));
        $this->assertNull($this->extension('ROLE_ADMIN')->url(new Person('I100')->setLifeSpan(1990, 2020, true)));
    }

    public function testAPersonAlreadyTiedIsNotInvited(): void
    {
        $this->assertNull($this->extension('ROLE_ADMIN')->url(TestEntityManager::person($this->entityManager, 'I1')->setLifeSpan(1990, null, false)));
    }

    private function extension(string $role): InvitationExtension
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => $role === $attribute);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $accountRepository = new AccountRepository($registry);

        return new InvitationExtension($security, new TestConfig(['site-role-admin' => 'ROLE_ADMIN']), $accountRepository, new PersonInvitationTarget(new PersonRepository($registry), $accountRepository, $this->entityManager, TestTwig::urlGenerator(), new MockClock('2026-06-15')), $this->adminUrlGenerator());
    }

    // The url written from what it is asked: controller, action, then the query
    private function adminUrlGenerator(): AdminUrlGeneratorInterface
    {
        $url = '';
        $query = [];
        $generator = $this->createStub(AdminUrlGeneratorInterface::class);
        $generator->method('unsetAll')->willReturnSelf();
        $generator->method('setController')->willReturnCallback(static function (string $controller) use (&$url, $generator): AdminUrlGeneratorInterface {
            $url = $controller;

            return $generator;
        });
        $generator->method('setAction')->willReturnCallback(static function (string $action) use (&$url, $generator): AdminUrlGeneratorInterface {
            $url .= '/' . $action;

            return $generator;
        });
        $generator->method('set')->willReturnCallback(static function (string $name, mixed $value) use (&$query, $generator): AdminUrlGeneratorInterface {
            $query[$name] = $value;

            return $generator;
        });
        $generator->method('generateUrl')->willReturnCallback(static function () use (&$url, &$query): string {
            return $url . '?' . http_build_query($query);
        });

        return $generator;
    }
}
