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
use c975L\GenealogyBundle\Service\AgendaView;
use c975L\GenealogyBundle\Service\CalendarToken;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// The agenda opens the view and date asked for; the calendar answers its token alone, and nothing while no token is set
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

    // The month of the date asked for, and that of the former month list's address
    public function testTheAgendaOpensTheMonthAsked(): void
    {
        $controller = $this->controller('token-1');
        $agendaView = new AgendaView($this->treeCalendar());

        $this->assertStringContainsString('avril 2026', (string) $controller->agenda($agendaView, new Request(['date' => '2026-04-17']))->getContent());
        $this->assertMatchesRegularExpression('/(février|February) \d{4}/', (string) $controller->agenda($agendaView, new Request(['mois' => '2']))->getContent());
    }

    // The day a date of a sheet leads to opens its month this year, whatever the year of the event, the 29th of February included, anything else falling back to today
    public function testTheAgendaOpensTheDayOfASheet(): void
    {
        $controller = $this->controller('token-1');
        $open = fn (string $day): string => (string) $controller->agenda(new AgendaView($this->treeCalendar()), new Request(['jour' => $day]))->getContent();

        $this->assertMatchesRegularExpression('#<strong>avril ' . date('Y') . '</strong>.*id="jour"[^>]*>\s*<span[^>]*>\s*<span[^>]*>[^<]*</span> 3\s#s', $open('04-03'));
        $this->assertMatchesRegularExpression('#<strong>février ' . date('Y') . '</strong>.*id="jour"[^>]*>\s*<span[^>]*>\s*<span[^>]*>[^<]*</span> 2[89]\s#s', $open('02-29'));
        $this->assertStringNotContainsString('id="jour"', $open('13-01') . $open('02-30') . $open('1'));
    }

    private function controller(string $token): CalendarController
    {
        $controller = new CalendarController(new CalendarToken(new TestConfig(['genealogy-calendar-token' => $token])), $this->treeCalendar());
        $container = new Container();
        $container->set('twig', TestTwig::create());
        $container->set('router', TestTwig::urlGenerator());
        $controller->setContainer($container);

        return $controller;
    }

    private function treeCalendar(): TreeCalendar
    {
        return new TreeCalendar($this->entityManager, TestTwig::urlGenerator(), TestTwig::translator());
    }
}
