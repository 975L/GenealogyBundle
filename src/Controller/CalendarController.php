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
use c975L\GenealogyBundle\Service\TreeCalendar;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// The calendar of the tree for an agenda application, which cannot sign in: the token of its address is its only guard
class CalendarController extends AbstractController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TreeCalendar $treeCalendar,
    ) {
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
