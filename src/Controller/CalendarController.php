<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Service\AgendaView;
use c975L\GenealogyBundle\Service\TreeCalendar;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The calendar of the tree: a page for the members, by month, week or day, and its address for an agenda application, which cannot sign in, the token of that address its only guard
class CalendarController extends AbstractController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TreeCalendar $treeCalendar,
    ) {
    }

    // AGENDA - the births, marriages and deaths laid out as a month calendar, and the address to subscribe to; "jour" (MM-DD), the day a date of a sheet leads to, opens this year's month on it; "mois" alone, the address of the former month list, still opens that month
    #[Route(
        path: '/agenda',
        name: 'genealogy_agenda',
        methods: ['GET']
    )]
    #[IsGranted('ROLE_USER')]
    public function agenda(AgendaView $agendaView, Request $request): Response
    {
        $today = new \DateTimeImmutable('today');
        $month = $request->query->getInt('mois');
        $day = self::day($request->query->getString('jour'), $today);
        $date = $day ?? \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('date')) ?: ($month >= 1 && $month <= 12 ? $today->setDate((int) $today->format('Y'), $month, 1) : $today);
        $token = (string) $this->configService->get('genealogy-calendar-token');

        return $this->render('@c975LGenealogy/calendar/agenda.html.twig', [
            'agenda' => $agendaView->of($date, $today, $day),
            'today' => $today,
            'subscription' => '' !== $token ? $this->generateUrl('genealogy_calendar', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL) : null,
        ]);
    }

    // The day of this year a "MM-DD" names, the 29th of February read on the 28th in a year without one, where the agenda shows it; null for anything else
    private static function day(string $text, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^(\d{2})-(\d{2})$/', $text, $matches) || !checkdate((int) $matches[1], (int) $matches[2], 2000)) {
            return null;
        }
        $first = $today->setDate((int) $today->format('Y'), (int) $matches[1], 1);

        return $first->modify('+' . (min((int) $matches[2], (int) $first->format('t')) - 1) . ' days');
    }

    // CALENDAR - compared in constant time, an empty token publishing nothing
    #[Route(
        path: '/agenda/{token}.ics',
        name: 'genealogy_calendar',
        requirements: ['token' => '[A-Za-z0-9_-]{1,128}'],
        methods: ['GET']
    )]
    public function calendar(string $token): Response
    {
        $expected = (string) $this->configService->get('genealogy-calendar-token');
        if ('' === $expected || !hash_equals($expected, $token)) {
            throw $this->createNotFoundException();
        }

        $response = new Response($this->treeCalendar->ics(), Response::HTTP_OK, ['Content-Type' => 'text/calendar; charset=utf-8']);
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }
}
