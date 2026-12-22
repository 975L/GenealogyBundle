<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller\Management;

use c975L\GenealogyBundle\Controller\Management\TreeCheckController;
use c975L\GenealogyBundle\Entity\Duplicate;
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Service\DateChecks;
use c975L\GenealogyBundle\Tests\Fixtures\ManagementControllerTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

// A pair of people is answered by an editor holding a valid token, a refused answer told rather than thrown
class TreeCheckControllerTest extends TestCase
{
    use ManagementControllerTrait;

    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    // The controller around the pairs given, as the container would build it
    private function controller(Duplicates $duplicates, bool $editor = true, bool $validToken = true): TreeCheckController
    {
        $request = $this->post();
        $request->setSession($this->session);
        $controller = new TreeCheckController($duplicates, $this->createStub(DateChecks::class), $this->adminConfig(), $this->keyTranslator());
        $controller->setContainer($this->managementContainer($request, $editor, $validToken));

        return $controller;
    }

    // The answer posted from the table
    private function post(): Request
    {
        return Request::create('/management/genealogy/tree-checks/duplicate/1', 'POST', ['_token' => 'token', 'answer' => Duplicate::DIFFERENT]);
    }

    public function testAnEditorAnswersAPair(): void
    {
        $duplicates = $this->createMock(Duplicates::class);
        $duplicates->expects($this->once())->method('resolve')->with(1, Duplicate::DIFFERENT)->willReturn(new Duplicate('item-1', 'item-2'));

        $response = $this->controller($duplicates)->duplicate($this->post(), 1);

        $this->assertSame('/' . TreeCheckController::ROUTE, $response->getTargetUrl());
        $this->assertSame(['flash.genealogy_duplicate_answered'], $this->session->getFlashBag()->get('success'));
    }

    public function testARefusedAnswerIsTold(): void
    {
        $duplicates = $this->createStub(Duplicates::class);
        $duplicates->method('resolve')->willThrowException(new \InvalidArgumentException('This pair is answered already.'));

        $this->controller($duplicates)->duplicate($this->post(), 1);

        $this->assertSame(['flash.genealogy_duplicate_refused'], $this->session->getFlashBag()->get('warning'));
    }

    public function testAnInvalidTokenAnswersNothing(): void
    {
        $duplicates = $this->createMock(Duplicates::class);
        $duplicates->expects($this->never())->method('resolve');

        $this->controller($duplicates, validToken: false)->duplicate($this->post(), 1);
    }

    public function testOnlyAnEditorAnswers(): void
    {
        $duplicates = $this->createMock(Duplicates::class);
        $duplicates->expects($this->never())->method('resolve');

        $this->expectException(AccessDeniedException::class);
        $this->controller($duplicates, editor: false)->duplicate($this->post(), 1);
    }
}
