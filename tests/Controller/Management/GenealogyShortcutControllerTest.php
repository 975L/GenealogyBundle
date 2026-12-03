<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GenealogyShortcutController;
use c975L\GenealogyBundle\Service\PreparationRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The dashboard tile asks the whole preparation of the next run for an administrator holding a valid token, nothing otherwise
class GenealogyShortcutControllerTest extends TestCase
{
    private PreparationRequest $preparationRequest;

    private Session $session;

    protected function setUp(): void
    {
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function controller(bool $admin = true, bool $validToken = true): GenealogyShortcutController
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('ROLE_ADMIN');
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($admin);
        $csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturn($validToken);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);
        $request = $this->post();
        $request->setSession($this->session);
        $requestStack = new RequestStack([$request]);

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.csrf.token_manager', $csrfTokenManager);
        $container->set('router', $router);
        $container->set('request_stack', $requestStack);
        $controller = new GenealogyShortcutController($this->preparationRequest, $configService, $translator);
        $controller->setContainer($container);

        return $controller;
    }

    private function post(): Request
    {
        return Request::create('/management/genealogy/prepare', 'POST', ['_token' => 'token']);
    }

    public function testAnAdministratorAsksThePreparation(): void
    {
        $response = $this->controller()->prepare($this->post());

        $this->assertTrue($this->preparationRequest->isAsked());
        $this->assertSame('/management', $response->getTargetUrl());
        $this->assertSame(['flash.genealogy_prepare_asked'], $this->session->getFlashBag()->get('success'));
    }

    public function testAnInvalidTokenAsksNothing(): void
    {
        $response = $this->controller(validToken: false)->prepare($this->post());

        $this->assertFalse($this->preparationRequest->isAsked());
        $this->assertSame('/management', $response->getTargetUrl());
    }

    public function testOnlyAnAdministratorAsksThePreparation(): void
    {
        $this->expectException(AccessDeniedException::class);

        try {
            $this->controller(admin: false)->prepare($this->post());
        } finally {
            $this->assertFalse($this->preparationRequest->isAsked());
        }
    }
}
