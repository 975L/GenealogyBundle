<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\MissingSources;
use c975L\UiBundle\Entity\FormField;
use c975L\UiBundle\Registry\FormPageUrlRegistry;
use c975L\UiBundle\Service\FormPrefillHelper;
use c975L\UiBundle\Service\FormSeeder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The missing records of the member's ancestors listed by generation, and one told about through a form sent to the site's address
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
    ) {
    }

    // INDEX - every generation of the member's ancestors still missing records, the nearest first
    #[Route(
        path: '/sources-manquantes',
        name: 'genealogy_missing_sources',
        methods: ['GET']
    )]
    public function index(): Response
    {
        return $this->render('@c975LGenealogy/missing/index.html.twig');
    }

    // TELL - the form a member tells about a missing record with, the record and their address filled in
    #[Route(
        path: '/sources-manquantes/{uid}/{kind}',
        name: 'genealogy_missing_source_tell',
        requirements: ['uid' => Person::ID_REQUIREMENT, 'kind' => 'birth|death|marriage'],
        methods: ['GET']
    )]
    public function tell(Request $request, FormSeeder $formSeeder, EntityManagerInterface $entityManager, FormPrefillHelper $formPrefillHelper, FormPageUrlRegistry $formPageUrlRegistry, string $uid, string $kind): RedirectResponse
    {
        $label = $this->missingSources->label($uid, $kind) ?? throw $this->createNotFoundException('Record not found');

        // The form seeded the first time it is asked for, idempotent afterwards
        $formSeeder->ensureForm(self::FORM, self::FIELDS, 'send_email', ['senderEmailField' => 'email']);
        $entityManager->flush();
        $formSeeder->writeQueuedTranslations();

        // The record named with the id the genealogy software shows, the uid meaning nothing to whoever reads the message
        $xref = 'marriage' === $kind ? $entityManager->getRepository(Family::class)->findOneBy(['uid' => $uid])?->getXref() : $entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid])?->getReference();
        $formPrefillHelper->prefill($request, self::FORM, ['email' => (string) $this->getUser()?->getUserIdentifier(), 'subject' => $label . ' (' . ($xref ?? $uid) . ')']);

        return $this->redirect($formPageUrlRegistry->get(self::FORM) ?? $this->generateUrl('ui_form_submit', ['name' => self::FORM]));
    }
}
