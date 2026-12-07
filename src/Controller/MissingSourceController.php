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
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\UiBundle\Entity\FormField;
use c975L\UiBundle\Registry\FormPageUrlRegistry;
use c975L\UiBundle\Service\FormPrefillHelper;
use c975L\UiBundle\Service\FormSeeder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// A missing record told about by a member, through a form sent to the site's address, or marked as searched for in vain by an editor so that it is no longer asked for
#[IsGranted('ROLE_USER')]
class MissingSourceController extends AbstractController
{
    // The form a member tells about a missing record with
    public const string FORM = 'genealogy_missing_source';

    // Its fields: the member's address and the record, both filled in, then what they know and a photo of the record
    private const array FIELDS = [
        'fr' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Acte', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Ce que vous savez (date, lieu, où le trouver)', null],
            'photo' => [FormField::TYPE_IMAGE, "Photo de l'acte", null, false],
        ],
        'en' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Record', null],
            'message' => [FormField::TYPE_TEXTAREA, 'What you know (date, place, where to find it)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Photo of the record', null, false],
        ],
        'es' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Acta', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Lo que sabe (fecha, lugar, dónde encontrarla)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto del acta', null, false],
        ],
    ];

    public function __construct(
        private readonly MissingSources $missingSources,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // TELL - the form a member tells about a missing record with, the record and their address filled in
    #[Route(
        path: '/sources-manquantes/{xref}/{kind}',
        name: 'genealogy_missing_source_tell',
        requirements: ['xref' => Person::XREF_REQUIREMENT, 'kind' => 'birth|death|marriage'],
        methods: ['GET']
    )]
    public function tell(Request $request, FormSeeder $formSeeder, EntityManagerInterface $entityManager, FormPrefillHelper $formPrefillHelper, FormPageUrlRegistry $formPageUrlRegistry, string $xref, string $kind): RedirectResponse
    {
        $label = $this->missingSources->label($xref, $kind) ?? throw $this->createNotFoundException('Record not found');

        // The form seeded the first time it is asked for, idempotent afterwards
        $formSeeder->ensureForm(self::FORM, self::FIELDS, 'send_email', ['senderEmailField' => 'email']);
        $entityManager->flush();
        $formSeeder->writeQueuedTranslations();

        $formPrefillHelper->prefill($request, self::FORM, ['email' => (string) $this->getUser()?->getUserIdentifier(), 'subject' => $label . ' (' . $xref . ')']);

        return $this->redirect($formPageUrlRegistry->get(self::FORM) ?? $this->generateUrl('ui_form_submit', ['name' => self::FORM]));
    }

    // UNFOUND - a missing record marked by an editor as searched for in vain, no longer asked for
    #[Route(
        path: '/sources-manquantes/{xref}/{kind}/introuvable',
        name: 'genealogy_missing_source_unfound',
        requirements: ['xref' => Person::XREF_REQUIREMENT, 'kind' => 'birth|death|marriage'],
        methods: ['POST']
    )]
    public function unfound(Request $request, ConfigServiceInterface $configService, UnfoundRecordRepository $unfoundRecordRepository, EntityManagerInterface $entityManager, string $xref, string $kind): RedirectResponse
    {
        $this->denyAccessUnlessGranted((string) $configService->get('site-role-editor'));
        if (!$this->isCsrfTokenValid('genealogy_unfound_' . $xref . '_' . $kind, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid token');
        }

        $label = $this->missingSources->label($xref, $kind) ?? throw $this->createNotFoundException('Record not found');
        if (null === $unfoundRecordRepository->findOneByRecord($xref, $kind)) {
            $entityManager->persist(new UnfoundRecord($xref, $kind, $label));
            $entityManager->flush();
        }
        $this->addFlash('success', $this->translator->trans('flash.genealogy_unfound', ['%record%' => $label], 'genealogy'));

        // Back to the page of the site the mark was given on
        $referer = (string) $request->headers->get('referer');

        return $this->redirect(str_starts_with($referer, $request->getSchemeAndHttpHost() . '/') ? $referer : $request->getBasePath() . '/');
    }
}
