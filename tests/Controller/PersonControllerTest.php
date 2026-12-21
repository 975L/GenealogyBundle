<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Controller\PersonController;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

// The member's own sheet from the menu: their sheet once tied, the search to say who they are otherwise or when changing it
#[RequiresPhpExtension('pdo_sqlite')]
class PersonControllerTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withTiedMember();
    }

    public function testTheSheetOfATiedMember(): void
    {
        $this->assertSame('/genealogy_person/' . TestEntityManager::uidOf($this->entityManager, 'I1'), $this->mySheet(1));
    }

    public function testTheSearchForAMemberNotTiedOrChanging(): void
    {
        $this->assertNull($this->mySheet(2));
        $this->assertNull($this->mySheet(1, ['changer' => '1']));
    }

    /** @param array<string, string> $query */
    private function mySheet(int $userId, array $query = []): ?string
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return $this->controller($userId)->mySheet(new Request($query), new AccountRepository($registry))->headers->get('Location');
    }

    // The controller seen by a member
    private function controller(int $userId): PersonController
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $controller = new PersonController(new PersonRepository($registry), $this->createStub(FamilyCircle::class), $this->createStub(FactFinder::class), $this->entityManager);
        $tokenStorage = new TokenStorage();
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($userId);
        $user->method('getRoles')->willReturn(['ROLE_USER']);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters = []): string => '/' . $route . '/' . implode('/', $parameters));
        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);
        $container->set('router', $router);
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('my-sheet');
        $container->set('twig', $twig);
        $controller->setContainer($container);

        return $controller;
    }
}
