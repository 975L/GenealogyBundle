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
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Service\DateChecks;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

// The screen of what the tree may hold wrong: the people who may be one, answered one person or two, and the dates that cannot be, to correct in the genealogy software
class TreeCheckController extends AbstractController
{
    // EasyAdmin prefixes the name with the Dashboard's, which gives management_XXX
    public const string ROUTE = 'management_genealogy_tree_checks';

    // The CSRF token id of an answer to a pair of people
    public const string DUPLICATE_TOKEN = 'genealogy_duplicate';

    public function __construct(
        private readonly Duplicates $duplicates,
        private readonly DateChecks $dateChecks,
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AdminRoute(path: '/genealogy/tree-checks', name: 'genealogy_tree_checks')]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted((string) $this->configService->get('site-role-editor'));

        return $this->render('@c975LGenealogy/management/tree_checks.html.twig', [
            'duplicates' => $this->duplicates->open(),
            'dateIssues' => $this->dateChecks->all(),
        ]);
    }

    // Answers a pair of people: one person, to merge in the genealogy software, or two
    #[AdminRoute(path: '/genealogy/tree-checks/duplicate/{id}', name: 'genealogy_duplicate', options: ['methods' => ['POST'], 'requirements' => ['id' => '\\d+']])]
    public function duplicate(Request $request, int $id): RedirectResponse
    {
        $this->denyAccessUnlessGranted((string) $this->configService->get('site-role-editor'));

        if ($this->isCsrfTokenValid(self::DUPLICATE_TOKEN, $request->request->getString('_token'))) {
            try {
                $this->duplicates->resolve($id, $request->request->getString('answer'));
                $this->addFlash('success', $this->translator->trans('flash.genealogy_duplicate_answered', [], 'genealogy'));
            } catch (\InvalidArgumentException) {
                $this->addFlash('warning', $this->translator->trans('flash.genealogy_duplicate_refused', [], 'genealogy'));
            }
        }

        return $this->redirectToRoute(self::ROUTE);
    }
}
