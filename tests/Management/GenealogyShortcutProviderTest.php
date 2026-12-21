<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Management;

use c975L\ConfigBundle\Management\ShortcutProviderInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GenealogyShortcutController;
use c975L\GenealogyBundle\Management\GenealogyShortcutProvider;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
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
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The maintenance tile asking the whole preparation again, held at the admin role, a warning while the request waits, and its click only asking, twice as once
class GenealogyShortcutProviderTest extends TestCase
{
    private PreparationRequest $preparationRequest;

    protected function setUp(): void
    {
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), new LockFactory(new InMemoryStore()), new TestFolders());
    }

    public function testTheTileWarnsWhileThePreparationWaits(): void
    {
        $tile = $this->provider()->getShortcuts()[0];
        $this->assertSame(GenealogyShortcutController::PREPARE_ROUTE, $tile['route']);
        $this->assertSame(ShortcutProviderInterface::CATEGORY_MAINTENANCE, $tile['category']);
        $this->assertSame('ROLE_ADMIN', $tile['role']);
        $this->assertSame(['label.genealogy_prepare_all', false, false], [$tile['label'], $tile['active'], $tile['warning']]);

        $this->preparationRequest->ask();
        $tile = $this->provider()->getShortcuts()[0];
        $this->assertSame(['label.genealogy_prepare_asked', false, true], [$tile['label'], $tile['active'], $tile['warning']]);
    }

    // A click asks the preparation, a second one changing nothing; a forged one asks nothing
    public function testAClickOnlyAsks(): void
    {
        $this->assertFalse($this->click(false)->preparationRequest->isAsked());
        $this->click(true);
        $this->click(true);
        $this->assertTrue($this->preparationRequest->isAsked());
        $this->preparationRequest->take();
        $this->assertFalse($this->preparationRequest->isAsked());
    }

    private function click(bool $validToken): self
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $controller = new GenealogyShortcutController($this->preparationRequest, $this->config(), $translator);
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn($validToken);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/management');
        $request = new Request(request: ['_token' => 'token']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack([$request]);
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $requestStack);
        $controller->setContainer($container);

        $this->assertSame('/management', $controller->prepare($request)->getTargetUrl());

        return $this;
    }

    private function provider(): GenealogyShortcutProvider
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new GenealogyShortcutProvider($translator, $this->config(), $this->preparationRequest);
    }

    private function config(): ConfigServiceInterface
    {
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturnCallback(static fn (string $slug): ?string => 'site-role-admin' === $slug ? 'ROLE_ADMIN' : null);

        return $config;
    }
}
