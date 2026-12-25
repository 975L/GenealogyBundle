<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller\Management;

use c975L\GenealogyBundle\Controller\Management\GedcomController;
use c975L\GenealogyBundle\Gedcom\ImportChecks;
use c975L\GenealogyBundle\Gedcom\ImportReport;
use c975L\GenealogyBundle\Repository\ImportLogRepository;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Tests\Fixtures\ManagementControllerTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

// A pair to check is answered by an administrator holding a valid token, a refused answer told rather than thrown
class GedcomControllerTest extends TestCase
{
    use ManagementControllerTrait;

    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    // The controller around the checks given, as the container would build it
    private function controller(ImportChecks $importChecks, bool $admin = true, bool $validToken = true): GedcomController
    {
        $request = $this->post();
        $request->setSession($this->session);
        $controller = new GedcomController($this->createStub(GedcomStore::class), $this->createStub(ImportLogRepository::class), $importChecks, $this->adminConfig(), $this->keyTranslator(), new NullLogger());
        $controller->setContainer($this->managementContainer($request, $admin, $validToken));

        return $controller;
    }

    // The answer posted from the table
    private function post(): Request
    {
        return Request::create('/management/genealogy/gedcom/check/1/0', 'POST', ['_token' => 'token', 'answer' => ImportChecks::DIFFERENT]);
    }

    public function testAnAdministratorAnswersAPair(): void
    {
        $importChecks = $this->createMock(ImportChecks::class);
        $importChecks->expects($this->once())->method('resolve')->with(1, 0, ImportChecks::DIFFERENT)->willReturn('item-1');

        $response = $this->controller($importChecks)->check($this->post(), 1, 0);

        $this->assertSame('/' . GedcomController::ROUTE, $response->getTargetUrl());
        $this->assertSame(['flash.genealogy_check_answered'], $this->session->getFlashBag()->get('success'));
    }

    public function testARefusedAnswerIsTold(): void
    {
        $importChecks = $this->createStub(ImportChecks::class);
        $importChecks->method('resolve')->willThrowException(new \InvalidArgumentException('This pair is answered already.'));

        $this->controller($importChecks)->check($this->post(), 1, 0);

        $this->assertSame(['flash.genealogy_check_refused'], $this->session->getFlashBag()->get('warning'));
    }

    public function testAnInvalidTokenAnswersNothing(): void
    {
        $importChecks = $this->createMock(ImportChecks::class);
        $importChecks->expects($this->never())->method('resolve');

        $this->controller($importChecks, validToken: false)->check($this->post(), 1, 0);
    }

    // The names come from the file sent, and EasyAdmin renders a flash as raw HTML
    public function testTheMediaWithoutTheirFileAreToldEscaped(): void
    {
        $field = $this->createStub(FormInterface::class);
        $field->method('getData')->willReturn(new UploadedFile(__FILE__, 'tree.ged', test: true));
        $form = $this->createStub(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(true);
        $form->method('get')->willReturn($field);
        $formFactory = $this->createStub(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);
        $gedcomStore = $this->createStub(GedcomStore::class);
        $gedcomStore->method('replace')->willReturn(new ImportReport([], 0, true, ['<b>item-1</b>.jpg']));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key, array $parameters): string => $key . ' ' . implode(' ', $parameters));

        $request = $this->post();
        $request->setSession($this->session);
        $container = $this->managementContainer($request, true, true);
        $container->set('form.factory', $formFactory);
        $controller = new GedcomController($gedcomStore, $this->createStub(ImportLogRepository::class), $this->createStub(ImportChecks::class), $this->adminConfig(), $translator, new NullLogger());
        $controller->setContainer($container);
        $controller->index($request);

        $this->assertSame(['flash.genealogy_gedcom_missing 1 &lt;b&gt;item-1&lt;/b&gt;.jpg'], $this->session->getFlashBag()->get('warning'));
    }

    public function testOnlyAnAdministratorAnswers(): void
    {
        $importChecks = $this->createMock(ImportChecks::class);
        $importChecks->expects($this->never())->method('resolve');

        $this->expectException(AccessDeniedException::class);
        $this->controller($importChecks, admin: false)->check($this->post(), 1, 0);
    }
}
