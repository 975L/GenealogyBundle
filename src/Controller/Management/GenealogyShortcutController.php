<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Service\PreparationRequest;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

// The dashboard tile asking the whole preparation again, as "c975l:genealogy:prepare --all" does by hand: the request only, the scheduled run carrying it out, so that a second click changes nothing and never draws beside a running preparation
class GenealogyShortcutController extends AbstractController
{
    // EasyAdmin prefixes this with the Dashboard's own route name, giving management_genealogy_prepare
    public const string PREPARE_ROUTE = 'management_genealogy_prepare';

    public function __construct(
        private readonly PreparationRequest $preparationRequest,
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // Asks the next scheduled run to draw everything again, for the administrator who deployed an update of the bundle
    #[AdminRoute(
        path: '/genealogy/prepare',
        name: 'genealogy_prepare',
        options: ['methods' => ['POST']]
    )]
    public function prepare(Request $request): RedirectResponse
    {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-admin'));

        if ($this->isCsrfTokenValid(self::PREPARE_ROUTE, $request->request->getString('_token'))) {
            $this->preparationRequest->ask();
            $this->addFlash('success', $this->translator->trans('flash.genealogy_prepare_asked', [], 'genealogy'));
        }

        return $this->redirectToRoute('management');
    }
}
