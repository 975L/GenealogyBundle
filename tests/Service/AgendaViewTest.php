<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Service\AgendaView;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// A month laid out in whole weeks from Monday, each day with the events of its date in any year, and the months around it
#[RequiresPhpExtension('pdo_sqlite')]
class AgendaViewTest extends TestCase
{
    private AgendaView $agendaView;

    protected function setUp(): void
    {
        $entityManager = TestEntityManager::withDemoTree();
        $this->agendaView = new AgendaView(new TreeCalendar($entityManager, TestTwig::urlGenerator(), TestTwig::translator()));
    }

    public function testAMonthInWholeWeeks(): void
    {
        $today = new \DateTimeImmutable('2026-04-03');
        $month = $this->agendaView->of($today, $today);

        $this->assertCount(5, $month['weeks']);
        $this->assertSame('2026-03-30', $month['weeks'][0][0]['date']->format('Y-m-d'));
        $this->assertFalse($month['weeks'][0][0]['current']);
        $this->assertSame('2026-05-03', $month['weeks'][4][6]['date']->format('Y-m-d'));
        $this->assertSame('2026-03-01', $month['previous']->format('Y-m-d'));
        $this->assertSame('2026-05-01', $month['next']->format('Y-m-d'));
        $friday = $month['weeks'][0][4];
        $this->assertTrue($friday['today']);
        $this->assertContains('I8', array_map(static fn ($event): ?string => $event->getPerson()?->getXref(), $friday['events']));
    }

    // Any date opens its whole month
    public function testADateOpensItsMonth(): void
    {
        $month = $this->agendaView->of(new \DateTimeImmutable('2026-04-17'), new \DateTimeImmutable('2026-01-01'));

        $this->assertSame('2026-04-01', $month['date']->format('Y-m-d'));
        $this->assertFalse($month['weeks'][2][4]['today']);
    }
}
