<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Controller\MissingSourceController;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Registry\FormPageUrlRegistry;
use c975L\UiBundle\Service\FormPrefillHelper;
use c975L\UiBundle\Service\FormSeeder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

// A member sent to the form telling about a record, filled in with it and their address
#[RequiresPhpExtension('pdo_sqlite')]
class MissingSourceControllerTest extends BookTestCase
{
    private Request $request;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->request = new Request();
        $this->request->setSession(new Session(new MockArraySessionStorage()));
    }

    public function testTheFormIsFilledInWithTheRecordAndTheMember(): void
    {
        $seeder = $this->createMock(FormSeeder::class);
        $seeder->expects($this->once())->method('ensureForm')->with(MissingSourceController::FORM);
        $prefill = new FormPrefillHelper();
        $response = $this->controller()->tell($this->request, $seeder, $this->entityManager, $prefill, new FormPageUrlRegistry(), TestEntityManager::uidOf($this->entityManager, 'I8'), 'birth');

        $this->assertSame('/ui_form_submit/genealogy_missing_source', $response->getTargetUrl());
        $this->assertSame(['email' => 'member@example.com', 'subject' => 'Naissance de Henri MARTIN (I8)'], $prefill->consume($this->request, MissingSourceController::FORM));
    }

    public function testAnUnknownRecordIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tell($this->request, $this->createStub(FormSeeder::class), $this->entityManager, new FormPrefillHelper(), new FormPageUrlRegistry(), 'I999', 'birth');
    }

    private function controller(): MissingSourceController
    {
        $requestStack = new RequestStack([$this->request]);
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser('member@example.com', null, ['ROLE_USER']), 'main', ['ROLE_USER']));

        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);
        $container->set('request_stack', $requestStack);
        $container->set('router', TestTwig::urlGenerator());
        $controller = new MissingSourceController(new MissingSources($this->entityManager, new TagAwareAdapter(new ArrayAdapter()), $this->repository(), TestTwig::translator()));
        $controller->setContainer($container);

        return $controller;
    }

    private function repository(): UnfoundRecordRepository
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new UnfoundRecordRepository($registry);
    }
}
