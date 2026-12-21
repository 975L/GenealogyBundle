<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller\Management;

use c975L\GenealogyBundle\Controller\Management\GenealogyShortcutController;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Tests\Fixtures\ManagementControllerTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

// The dashboard tile asks the whole preparation of the next run for an administrator holding a valid token, nothing otherwise
class GenealogyShortcutControllerTest extends TestCase
{
    use ManagementControllerTrait;

    private PreparationRequest $preparationRequest;

    private Session $session;

    protected function setUp(): void
    {
        $this->preparationRequest = new PreparationRequest(new ArrayAdapter(), new LockFactory(new InMemoryStore()), new TestFolders());
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function controller(bool $admin = true, bool $validToken = true): GenealogyShortcutController
    {
        $request = $this->post();
        $request->setSession($this->session);
        $controller = new GenealogyShortcutController($this->preparationRequest, $this->adminConfig(), $this->keyTranslator());
        $controller->setContainer($this->managementContainer($request, $admin, $validToken));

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
