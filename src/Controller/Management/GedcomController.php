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
use c975L\GenealogyBundle\Form\GedcomImportType;
use c975L\GenealogyBundle\Gedcom\AnselGedcomException;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Repository\ImportLogRepository;
use c975L\GenealogyBundle\Service\GedcomStore;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

// The screen taking a new GEDCOM, exported by the genealogy software, as the tree of the site, with the last imports beside it
class GedcomController extends AbstractController
{
    // EasyAdmin prefixes the name with the Dashboard's, which gives management_XXX
    public const string ROUTE = 'management_genealogy_gedcom';

    public function __construct(
        private readonly GedcomStore $gedcomStore,
        private readonly ImportLogRepository $importLogRepository,
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AdminRoute(path: '/genealogy/gedcom', name: 'genealogy_gedcom', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request): Response
    {
        // The whole tree is replaced: the bar of the site's settings, not of its content
        $this->denyAccessUnlessGranted((string) $this->configService->get('site-role-admin'));

        $form = $this->createForm(GedcomImportType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            if ($file instanceof UploadedFile) {
                $this->import($file, (bool) $form->get('force')->getData());

                return $this->redirectToRoute(self::ROUTE);
            }
        }

        return $this->render('@c975LGenealogy/management/gedcom.html.twig', [
            'form' => $form,
            'logs' => $this->importLogRepository->findBy([], ['id' => \SortDirection::Descending], 10),
        ]);
    }

    // Imports the file sent and says what it did; a refused file, a running import or a failure are reported rather than answered by an error page, the tree staying as it was
    private function import(UploadedFile $file, bool $force): void
    {
        set_time_limit(0);
        try {
            $report = $this->gedcomStore->replace($file->getPathname(), $force);
        } catch (AnselGedcomException) {
            $this->addFlash('danger', $this->translator->trans('flash.genealogy_gedcom_ansel', [], 'genealogy'));

            return;
        } catch (InvalidGedcomException) {
            $this->addFlash('danger', $this->translator->trans('flash.genealogy_gedcom_unreadable', [], 'genealogy'));

            return;
        } catch (ImportBusyException) {
            $this->addFlash('warning', $this->translator->trans('flash.genealogy_gedcom_busy', [], 'genealogy'));

            return;
        } catch (\Throwable $exception) {
            // The details go to the log, never to the page: they may name the database
            $this->logger->error('GEDCOM import failed', ['exception' => $exception]);
            $this->addFlash('danger', $this->translator->trans('flash.genealogy_gedcom_failed', [], 'genealogy'));

            return;
        }

        if ($report->unchanged) {
            $this->addFlash('info', $this->translator->trans('flash.genealogy_gedcom_unchanged', [], 'genealogy'));

            return;
        }

        $this->addFlash('success', $this->translator->trans('flash.genealogy_gedcom_imported', [
            '%people%' => $report->counts['people'],
            '%families%' => $report->counts['families'],
            '%removed%' => $report->removed,
        ], 'genealogy'));
    }
}
