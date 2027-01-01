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
        'pt' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Assento', null],
            'message' => [FormField::TYPE_TEXTAREA, 'O que sabe (data, local, onde o encontrar)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografia do assento', null, false],
        ],
        'it' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Atto', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Quello che sai (data, luogo, dove trovarlo)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto dell\'atto', null, false],
        ],
        'no' => [
            'email' => [FormField::TYPE_EMAIL, 'E-post', null],
            'subject' => [FormField::TYPE_TEXT, 'Dokument', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Det du vet (dato, sted, hvor det finnes)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Bilde av dokumentet', null, false],
        ],
        'sv' => [
            'email' => [FormField::TYPE_EMAIL, 'E-post', null],
            'subject' => [FormField::TYPE_TEXT, 'Handling', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Det du vet (datum, plats, var den finns)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto av handlingen', null, false],
        ],
        'nl' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Akte', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Wat u weet (datum, plaats, waar ze te vinden is)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto van de akte', null, false],
        ],
        'de' => [
            'email' => [FormField::TYPE_EMAIL, 'E-Mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Urkunde', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Was Sie wissen (Datum, Ort, Fundstelle)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto der Urkunde', null, false],
        ],
        'fi' => [
            'email' => [FormField::TYPE_EMAIL, 'Sähköposti', null],
            'subject' => [FormField::TYPE_TEXT, 'Asiakirja', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Mitä tiedät (päivämäärä, paikka, mistä se löytyy)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Valokuva asiakirjasta', null, false],
        ],
        'da' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Dokument', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Det, du ved (dato, sted, hvor det findes)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto af dokumentet', null, false],
        ],
        'pl' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Akt', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Co wiesz (data, miejsce, gdzie go znaleźć)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Zdjęcie aktu', null, false],
        ],
        'el' => [
            'email' => [FormField::TYPE_EMAIL, 'Email', null],
            'subject' => [FormField::TYPE_TEXT, 'Πράξη', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Όσα γνωρίζετε (ημερομηνία, τόπος, πού βρίσκεται)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Φωτογραφία της πράξης', null, false],
        ],
        'cs' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Zápis', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Co víte (datum, místo, kde ho najít)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografie zápisu', null, false],
        ],
        'hu' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Irat', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Amit tud róla (dátum, hely, hol található)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Az irat fényképe', null, false],
        ],
        'ro' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Act', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Ce știți (dată, loc, unde poate fi găsit)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografia actului', null, false],
        ],
        'sk' => [
            'email' => [FormField::TYPE_EMAIL, 'E-mail', null],
            'subject' => [FormField::TYPE_TEXT, 'Matričný záznam', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Čo viete (dátum, miesto, kde ho nájsť)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografia záznamu', null, false],
        ],
        'bg' => [
            'email' => [FormField::TYPE_EMAIL, 'Имейл', null],
            'subject' => [FormField::TYPE_TEXT, 'Акт', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Какво знаете (дата, място, къде може да се намери)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Снимка на акта', null, false],
        ],
        'hr' => [
            'email' => [FormField::TYPE_EMAIL, 'E-pošta', null],
            'subject' => [FormField::TYPE_TEXT, 'Matični zapis', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Ono što znate (datum, mjesto, gdje se može pronaći)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografija zapisa', null, false],
        ],
        'sl' => [
            'email' => [FormField::TYPE_EMAIL, 'E-pošta', null],
            'subject' => [FormField::TYPE_TEXT, 'Matični vpis', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Kaj veste (datum, kraj, kje ga najti)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Fotografija matičnega vpisa', null, false],
        ],
        'et' => [
            'email' => [FormField::TYPE_EMAIL, 'E-post', null],
            'subject' => [FormField::TYPE_TEXT, 'Akt', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Mida te teate (kuupäev, koht, kust seda leida)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Foto aktist', null, false],
        ],
        'lv' => [
            'email' => [FormField::TYPE_EMAIL, 'E-pasts', null],
            'subject' => [FormField::TYPE_TEXT, 'Akts', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Ko jūs zināt (datums, vieta, kur to atrast)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Akta fotoattēls', null, false],
        ],
        'lt' => [
            'email' => [FormField::TYPE_EMAIL, 'El. paštas', null],
            'subject' => [FormField::TYPE_TEXT, 'Aktas', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Ką žinote (data, vieta, kur jį rasti)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Akto nuotrauka', null, false],
        ],
        'is' => [
            'email' => [FormField::TYPE_EMAIL, 'Netfang', null],
            'subject' => [FormField::TYPE_TEXT, 'Frumskjal', null],
            'message' => [FormField::TYPE_TEXTAREA, 'Það sem þú veist (dagsetning, staður, hvar það er að finna)', null],
            'photo' => [FormField::TYPE_IMAGE, 'Mynd af frumskjalinu', null, false],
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
