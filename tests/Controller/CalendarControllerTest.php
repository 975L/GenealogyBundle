<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Controller\CalendarController;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// The calendar answers its token alone, and nothing while no token is set
#[RequiresPhpExtension('pdo_sqlite')]
class CalendarControllerTest extends BookTestCase
{
    public function testTheRightTokenGetsTheCalendar(): void
    {
        $response = $this->controller('token-1')->calendar('token-1');

        $this->assertSame('text/calendar; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('BEGIN:VCALENDAR', (string) $response->getContent());
    }

    public function testAWrongTokenGetsNothing(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller('token-1')->calendar('token-2');
    }

    public function testNoTokenSetPublishesNothing(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller('')->calendar('');
    }

    private function controller(string $token): CalendarController
    {
        return new CalendarController(new TestConfig(['genealogy-calendar-token' => $token]), new TreeCalendar($this->entityManager, TestTwig::urlGenerator(), TestTwig::translator()));
    }
}
