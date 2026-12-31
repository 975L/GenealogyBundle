<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Templates;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Service\AgendaView;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestChartProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestIntroProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Markup;
use Twig\TwigFunction;

// Renders member pages on the demo tree in a bare layout, so a missing variable, route argument or translation fails here
#[RequiresPhpExtension('pdo_sqlite')]
class MembersPagesTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    private Environment $twig;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();

        $this->twig = TestTwig::create(null, $this->entityManager);
    }

    private function person(string $xref): Person
    {
        return TestEntityManager::person($this->entityManager, $xref);
    }

    // The uid of the person or family holding this id in the demo tree
    private function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }

    public function testAPersonSheet(): void
    {
        $person = $this->person('I8');
        $person->replaceMedia([new Media('O1')->setPath('Photos/item-1.jpg')->setTitle('Item 1'), new Media('O2')->setPath('')->setTitle('Item 2')]);
        $fact = new Fact()->setDate(new \DateTimeImmutable('2026-01-31'))->setPerson('Henri MARTIN')->setUid($this->uid('I8'))->setContent('Built the family table');
        $person->getEvents()->first()?->setAddress('1 Main street, 00001');
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => [$fact]]);

        // The years read in the life, never repeated above the sheet
        $this->assertStringNotContainsString('section-eyebrow', $html);
        $this->assertStringNotContainsString('genealogy_person_pdf', $html);
        $this->assertStringContainsString('href="/genealogy_tree/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('src="/bundles/c975lgenealogy/images/charts/arbre.svg"', $html);
        $this->assertStringContainsString('3 avril 1921', $html);
        // The day of a birth leads to the agenda, its year left beside it, and the life tells the marriage and the births of the children
        $this->assertStringContainsString('href="/genealogy_agenda/04-03/jour"', $html);
        $this->assertMatchesRegularExpression('#>3 avril</a> 1921#', $html);
        $this->assertStringContainsString('<strong>Mariage</strong> avec <a href="/genealogy_person/' . $this->uid('I9') . '">Marie ROUX</a>', $html);
        $this->assertStringContainsString('<strong>Naissance</strong> de son fils <a href="/genealogy_person/' . $this->uid('I6') . '">Paul MARTIN</a>', $html);
        // A union told with its full date beside the spouse
        $this->assertStringContainsString('<span class="genealogy-people__years">× 20/10/1948</span>', $html);
        $this->assertStringContainsString('Grenoble, France', $html);
        // An event written by its component, its place linked and its address after it
        $this->assertMatchesRegularExpression('#<strong>[^<]+</strong> · <a class="genealogy-day"[^>]+>[^<]+</a> \d+ · <a href="/genealogy_place/\d+">[^<]+</a> · 1 Main street, 00001#', $html);
        $this->assertStringContainsString('Opened his own workshop after the war', $html);
        $this->assertStringContainsString('href="/genealogy_person/' . $this->uid('I12') . '"', $html);
        // A relative written as everywhere else: name, life span and id
        $this->assertMatchesRegularExpression('#<a href="/genealogy_person/' . $this->uid('I12') . '">Émile MARTIN</a> <span class="genealogy-people__years">[^<]* · I12</span>#', $html);
        $this->assertStringContainsString('href="/genealogy_chart_archive/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('href="/genealogy_chart_wheel/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('href="/genealogy_chart_tree/' . $this->uid('I8') . '/ascendants"', $html);
        $this->assertStringContainsString('src="/bundles/c975lgenealogy/images/charts/sablier.svg"', $html);
        $this->assertStringContainsString('data-genealogy-archive', $html);
        // The zip of every PDF told by its icon, in a button of the main colour
        $this->assertMatchesRegularExpression('#<span class="btn btn-primary">\s*<span class="genealogy-generated__icon">\s*<svg[^>]+aria-label="ZIP">.*?</svg>\s*</span>\s*<span class="genealogy-generated__label">\s*Télécharger tous les PDF\s*</span>#', $html);
        // A PDF told by the sign on its picture and not by its label, saying before its button that a click draws it as long as none is
        $this->assertMatchesRegularExpression('#images/charts/ascendants\.svg" alt="" loading="lazy">\s*<span class="genealogy-generated__format">\s*<svg[^>]+aria-label="PDF">(?:(?!</svg>).)*</svg>\s*</span>\s*</span>\s*<span class="genealogy-generated__date" data-genealogy-undrawn>Sera créé au clic</span>\s*<span class="btn btn-secondary">\s*<span class="genealogy-generated__label">\s*Arbre ascendants\s*</span>#', $html);
        $this->assertStringNotContainsString('(PDF)', $html);
        // A page seen on the site told by a sign of its own
        $this->assertMatchesRegularExpression('#images/charts/arbre\.svg" alt="" loading="lazy">\s*<span class="genealogy-generated__format">\s*<svg[^>]+aria-hidden="true">(?:(?!</svg>).)*</svg>\s*</span>\s*</span>\s*<span class="btn btn-secondary">\s*<span class="genealogy-generated__label">\s*Arbre interactif\s*</span>#', $html);
        // Once drawn, its day alone in the same place
        $drawn = $this->twig->render('@c975LGenealogy/person/_tile_button.html.twig', ['label' => 'Item 1', 'pdf' => true, 'date' => new \DateTimeImmutable('2026-01-31 10:00')]);
        $this->assertStringNotContainsString('data-genealogy-undrawn', $drawn);
        $this->assertMatchesRegularExpression('#<time class="genealogy-generated__date" datetime="2026-01-31">Créé : 31/01/2026</time>\s*<span class="btn btn-secondary">#', $drawn);
        // Without a picture, its sign stays in the button
        $this->assertStringNotContainsString('genealogy-generated__format', $drawn);
        $this->assertMatchesRegularExpression('#<span class="genealogy-generated__icon">\s*<svg[^>]+aria-label="PDF">#', $drawn);
        $this->assertStringNotContainsString('genealogy_chart_tree_sheets', $html);
        $this->assertStringContainsString('Arbre interactif', $html);
        $this->assertStringContainsString('Petits-enfants', $html);
        $this->assertStringContainsString('href="/item_route/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('src="/images/item-1.svg"', $html);
        $this->assertStringContainsString('href="/item-online/' . $this->uid('I8') . '"', $html);
        // A document opens on its page, which holds its transcription
        $this->assertStringContainsString('href="/genealogy_document/Photos/item-1.jpg"', $html);
        $this->assertStringContainsString('Item 1', $html);
        $this->assertStringContainsString('Item 2', $html);
        $this->assertStringNotContainsString('href="/genealogy_media_file/"', $html);
        $this->assertStringContainsString('Built the family table', $html);
        // The life's events each in its family, told by their icon and text without a legend
        $this->assertStringNotContainsString('genealogy-life__legend', $html);
        $this->assertStringContainsString('genealogy-event genealogy-event--birth genealogy-event--birt', $html);
        // The tie of an account to a sheet is changed on « My sheet », offered only on the member's own sheet
        $this->assertStringNotContainsString('genealogy_claim', $html);
        $this->assertStringNotContainsString('genealogy_my_sheet', $html);
        $this->assertStringNotContainsString('Inviter par email', $html);
        $this->assertStringNotContainsString('genealogy_reliability', $html);
        $this->assertStringContainsString('1 Main street, 00001', $html);
        // The kinship with anybody, and the map of the ancestors for a person who has some
        $this->assertStringNotContainsString('genealogy-person__kinship', $html);
        $this->assertStringContainsString('href="/genealogy_ancestor_map/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('src="/bundles/c975lgenealogy/images/charts/carte.svg"', $html);
        $this->assertStringContainsString('href="/genealogy_ancestor_implexes/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('src="/bundles/c975lgenealogy/images/charts/implexes.svg"', $html);
        $parentless = $this->person('I2');
        $this->assertStringNotContainsString('genealogy_ancestor_', $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $parentless, 'circle' => new FamilyCircle($this->entityManager)->of($parentless), 'facts' => []]));

        $twig = TestTwig::create(null, $this->entityManager);
        $twig->addGlobal('test_me', $person);
        $twig->addGlobal('test_invitation_url', '/management/invitation/new?target=genealogy_person&reference=I8');
        $twig->addGlobal('test_report_open', false);
        $own = $twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);
        $this->assertStringContainsString('href="/genealogy_my_sheet/1"', $own);
        $this->assertStringContainsString('href="/management/invitation/new?target=genealogy_person&amp;reference=I8" rel="nofollow">Inviter par email</a>', $own);
        $this->assertStringNotContainsString('genealogy-person__kinship', $own);

        // The report fold closing the sheet, in a section of its own once reports are open on it, and no empty section while they are closed
        $this->assertStringNotContainsString('genealogy-report', $own);
        $twig->addGlobal('test_report_open', true);
        $reported = $twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);
        $this->assertMatchesRegularExpression('#<section class="block-section genealogy-report">\s*<div class="section-wrap"><details class="report-fold" data-report="person/' . $this->uid('I8') . '"></details></div>#', $reported);

        // On the sheet of a relative of the member, how they are related and the path between them
        $twig->addGlobal('test_me', $this->person('I3'));
        $relative = $twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);
        $this->assertStringContainsString('Votre lien : l&#039;arrière-grand-père', $relative);
        $this->assertStringContainsString('href="/genealogy_kinship/' . $this->uid('I8') . '"', $relative);
    }

    // The notes under the person's own events and unions, escaped, not under those of a relative, and the other names above the life
    public function testTheEventNotesAndOtherNamesOfASheet(): void
    {
        $person = $this->person('I8');
        $this->person('I12')->getEvent('DEAT')?->setNotes(['Note of a relative']);
        $circle = new FamilyCircle($this->entityManager)->of($person);
        $circle['unions'][0]['family']->getEvent('MARR')?->setNotes(["At noon\n<b>in the rain</b>"]);
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => $circle, 'facts' => []]);

        $this->assertStringContainsString('<p class="genealogy-event__note">Apprenticed at fourteen in the workshop of a neighbour.</p>', $html);
        $this->assertStringContainsString('&lt;b&gt;in the rain&lt;/b&gt;</p>', $html);
        $this->assertStringContainsString('de son père <a href="/genealogy_person/' . $this->uid('I12') . '">', $html);
        $this->assertStringNotContainsString('Note of a relative', $html);
        $this->assertStringNotContainsString('genealogy-person__names', $html);

        $wife = $this->person('I9');
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $wife, 'circle' => new FamilyCircle($this->entityManager)->of($wife), 'facts' => []]);
        $this->assertStringContainsString('<p class="genealogy-person__names">Dit aussi : Mariette ROUX</p>', $html);
    }

    // The introduction of the application at the head of the sheet, sanitized as rich text
    public function testTheIntroductionOfASheetIsSanitized(): void
    {
        $person = $this->person('I8');
        TestIntroProvider::$intro = '<p>item-1</p><script>alert(1)</script>';
        try {
            $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);
        } finally {
            TestIntroProvider::$intro = null;
        }

        $this->assertStringContainsString('<section class="block-section genealogy-intro">', $html);
        $this->assertStringContainsString('<div class="section-wrap"><p>item-1</p>alert(1)</div>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    // The others born, married or dead on the day and month the person was born, whatever the year, linked to their sheet and to the agenda
    public function testTheSameDayOnASheet(): void
    {
        $person = $this->person('I8');
        $other = new Person('I777')->setName('Item', 'SAMEDAY');
        $other->replaceEvents([new Event('BIRT')->setDate(GedcomDate::parse('3 APR 1950'))]);
        $this->entityManager->persist($other);
        $this->entityManager->flush();
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);

        $this->assertStringContainsString('Le même jour, un 3 avril', $html);
        $this->assertStringContainsString('href="/genealogy_person/' . $other->getUid() . '"', $html);
        $this->assertStringContainsString('<span class="genealogy-event__where">1950</span>', $html);
        $this->assertSame(1, substr_count($html, 'id="meme-jour"'));
        // The other way round
        $theirs = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $other, 'circle' => new FamilyCircle($this->entityManager)->of($other), 'facts' => []]);
        $this->assertStringContainsString('href="/genealogy_person/' . $this->uid('I8') . '"', $theirs);
    }

    // The namesakes linked to their sheet, and to the path between them when the tree ties them
    public function testTheHomonymsOnASheet(): void
    {
        $person = $this->person('I3');
        $father = $person->getFather() ?? throw new \LogicException('No father.');
        $stranger = new Person('I777')->setName($person->getFirstName(), $person->getSurname());
        $father->setName($person->getFirstName(), $father->getSurname());
        $this->entityManager->persist($stranger);
        $this->entityManager->flush();
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);

        $this->assertSame(1, substr_count($html, 'id="homonymes"'));
        $this->assertStringContainsString('href="/genealogy_person/' . $stranger->getUid() . '"', $html);
        $this->assertStringContainsString('aucun lien de sang connu', $html);
        $this->assertMatchesRegularExpression('#<a href="/genealogy_kinship/' . $father->getUid() . '[^"]*' . $person->getUid() . '" rel="nofollow">le père</a>#', $html);
    }

    // A cousin of another generation is told with the generations apart, a short name alone misleading
    public function testTheGenerationsApartOfANamesake(): void
    {
        $person = $this->person('I3');
        $render = fn (int $removed): string => $this->twig->render('@c975LGenealogy/person/_homonyms.html.twig', ['title' => 'Item', 'person' => $person, 'homonyms' => [['person' => $this->person('I8'), 'relation' => 'cousin_1', 'parameters' => [], 'removed' => $removed]]]);

        $this->assertStringContainsString("Avec 4 génération(s) d'écart.</a>", html_entity_decode($render(4), \ENT_QUOTES));
        $this->assertStringNotContainsString('écart', $render(0));
    }

    // Sheet history: every day shown, old to new values, long texts new only, removed ones without words, nothing for unknown people
    public function testTheHistoryOfASheet(): void
    {
        $person = $this->person('I8');
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::EVENT, 'DEAT', HistoryAction::Changed, ['', '1999', '', ''], ['', '9 OCT 1999', '<Town-A>', ''], new \DateTimeImmutable('2026-01-31')));
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), 'note', null, HistoryAction::Changed, ['Former note'], ['Latest note'], new \DateTimeImmutable('2026-02-01'), false));
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), 'note', null, HistoryAction::Removed, ['Gone note'], null, new \DateTimeImmutable('2026-02-02')));
        // A note of an event under the name of that event, by its latest version alone, and another name
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::EVENT_NOTE, 'DEAT', HistoryAction::Changed, ['Former words'], ['Latest words'], new \DateTimeImmutable('2026-02-01')));
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::OTHER_NAME, null, HistoryAction::Added, null, ['Riton MARTIN'], new \DateTimeImmutable('2026-02-01')));
        // A document added, leading to its page
        $this->entityManager->persist(new Media('O5')->setPath('Photos/item-5.jpg'));
        $this->entityManager->persist(new HistoryEntry($this->uid('I8'), HistoryEntry::MEDIA, 'O5', HistoryAction::Added, null, ['Item 5'], new \DateTimeImmutable('2026-02-02')));
        $this->entityManager->flush();
        $render = fn (Person $person): string => $this->twig->render('@c975LGenealogy/person/_history.html.twig', ['person' => $person]);
        $html = $render($person);

        $this->assertStringContainsString('<del>1999</del> → 9 octobre 1999 · &lt;Town-A&gt;', $html);
        // Each date alone in its column, never told as an upper bound
        $this->assertStringContainsString('<dt>01/02/2026</dt>', $html);
        $this->assertStringNotContainsString('Au plus tard', $html);
        $this->assertStringContainsString('<strong>Notes</strong> · Latest note', $html);
        $this->assertMatchesRegularExpression('#<strong><a href="/genealogy_document/Photos/item-5.jpg">[^<]+</a></strong> · Item 5#', $html);
        $this->assertStringContainsString('<strong>Décès (note)</strong> · Latest words', $html);
        $this->assertStringNotContainsString('Former words', $html);
        $this->assertStringContainsString('<strong>Autre nom</strong> · Riton MARTIN', $html);
        $this->assertStringNotContainsString('Former note', $html);
        $this->assertStringNotContainsString('Gone note', $html);
        $this->assertStringContainsString('genealogy-history__entry--removed', $html);
        $this->assertStringContainsString('<strong>Union</strong> · Henri MARTIN × Marie ROUX', $html);
        $this->assertStringNotContainsString('<details', $html);

        foreach (['2026-03-01', '2026-03-02', '2026-03-03'] as $day) {
            $this->entityManager->persist(new HistoryEntry($this->uid('I8'), 'name', null, HistoryAction::Changed, ['A'], ['B'], new \DateTimeImmutable($day)));
        }
        $this->entityManager->flush();
        $whole = $render($person);
        $this->assertStringNotContainsString('<details', $whole);
        $this->assertStringContainsString('<dt>02/03/2026</dt>', $whole);
        $this->assertStringContainsString('<dt>31/01/2026</dt>', $whole);
        $stranger = new Person('I999')->setName('Zoe', 'Item');
        $this->entityManager->persist($stranger);
        $this->entityManager->flush();
        $this->assertSame('', trim($render($stranger)));
    }

    // A tree holding the person alone left out: no descendants nor hourglass without children, no ancestors nor hourglass without parents
    public function testTheTreesHoldingThePersonAloneAreLeftOut(): void
    {
        $childless = $this->twig->render('@c975LGenealogy/person/_documents.html.twig', ['person' => $this->person('I3')]);
        $parentless = $this->twig->render('@c975LGenealogy/person/_documents.html.twig', ['person' => $this->person('I11')]);

        $this->assertStringContainsString('href="/genealogy_chart_tree/' . $this->uid('I3') . '/ascendants"', $childless);
        $this->assertStringNotContainsString('/' . $this->uid('I3') . '/descendants"', $childless);
        $this->assertStringNotContainsString('/' . $this->uid('I3') . '/sablier"', $childless);
        $this->assertStringContainsString('href="/genealogy_chart_tree/' . $this->uid('I11') . '/descendants"', $parentless);
        $this->assertStringNotContainsString('/' . $this->uid('I11') . '/ascendants"', $parentless);
        $this->assertStringNotContainsString('/' . $this->uid('I11') . '/sablier"', $parentless);
    }

    // The downloads an application follows told under each PDF instead of its drawing, its notice standing between the zip and the list
    public function testTheDownloadsAnApplicationFollows(): void
    {
        $context = ['person' => $this->person('I3'), 'notice' => new Markup('<p>Notice 1</p>', 'UTF-8')];
        $html = $this->twig->render('@c975LGenealogy/person/_documents.html.twig', [...$context, 'downloads' => [
            'roue' => ['date' => new \DateTimeImmutable('2026-01-31 10:00'), 'current' => true],
            'garde' => ['date' => new \DateTimeImmutable('2026-01-30 10:00'), 'current' => false],
        ]]);

        $this->assertStringContainsString('<time class="genealogy-generated__date" datetime="2026-01-31">Téléchargé le 31/01/2026, à jour</time>', $html);
        $this->assertStringContainsString('<time class="genealogy-generated__date" datetime="2026-01-30">Téléchargé le 30/01/2026, arbre modifié depuis</time>', $html);
        $this->assertStringContainsString('Sera créé au clic', $html);
        $this->assertMatchesRegularExpression('#data-genealogy-archive.*<p>Notice 1</p>.*<template data-genealogy-downloaded>\s*<time[^>]+>Téléchargé le [\d/]+, à jour</time>.*data-genealogy-charts#s', $html);

        // Followed without any download yet, then not followed at all
        $this->assertStringContainsString('<template data-genealogy-downloaded>', $this->twig->render('@c975LGenealogy/person/_documents.html.twig', [...$context, 'downloads' => []]));
        $this->assertStringNotContainsString('<template', $this->twig->render('@c975LGenealogy/person/_documents.html.twig', [...$context, 'downloads' => null]));
        $this->assertStringNotContainsString('<template', $this->twig->render('@c975LGenealogy/person/_documents.html.twig', $context));
    }

    // The PDF to download first, those of the application leading and each dated once drawn, then what is seen on the site, the pages of the application last
    public function testTheDocumentsOfASheetInTwoGroups(): void
    {
        $book = (string) new TestChartProvider(sys_get_temp_dir() . '/c975l-genealogy-test-charts')->path('item-1', $this->uid('I3'), true);
        new Filesystem()->touch($book, (int) mktime(20, 58, 0, 12, 8, 2026));
        try {
            $html = $this->twig->render('@c975LGenealogy/person/_documents.html.twig', ['person' => $this->person('I3')]);
        } finally {
            new Filesystem()->remove($book);
        }

        $order = array_map(static fn (string $part): int | false => strpos($html, $part), ['PDF à télécharger', 'href="/item_route/' . $this->uid('I3') . '"', 'href="/genealogy_chart_wheel/' . $this->uid('I3') . '"', 'href="/genealogy_ancestor_implexes/' . $this->uid('I3') . '"', 'À consulter', 'href="/genealogy_tree/' . $this->uid('I3') . '"', 'href="/genealogy_wheel/' . $this->uid('I3') . '"', 'href="/genealogy_tree_3d/' . $this->uid('I3') . '"', 'href="/genealogy_ancestor_map/' . $this->uid('I3') . '"', 'href="/item-online/' . $this->uid('I3') . '"']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
        $this->assertSame(1, substr_count($html, '<time class="genealogy-generated__date"'));
        $this->assertStringContainsString('>Créé : 08/12/2026</time>', $html);

        // Each PDF opens in its own tab, the pages of the site staying in this one
        $charts = substr_count($html, 'data-genealogy-chart>') + substr_count($html, 'data-genealogy-chart ');
        $this->assertGreaterThan(0, $charts);
        $this->assertSame($charts, substr_count($html, 'data-genealogy-chart target="_blank" rel="noopener"'));
        $this->assertSame($charts, substr_count($html, 'target="_blank"'));
    }

    // Sources cited, website links without referrer, unknown source keeping its page, scan citations linking to the act page
    public function testTheSourcesLinksAndAssociationsOfASheet(): void
    {
        $this->entityManager->persist(new Media('O50')->setPath('Records/item-50.jpg'));
        $this->entityManager->persist(new Media('O51')->setPath('item-51.tif'));
        $this->entityManager->flush();
        $person = $this->person('I8');
        $person->setCitations([['source' => 'S1', 'page' => 'Page 12', 'note' => 'Read in the register'], ['source' => 'S9', 'page' => 'Page 3, https://example.org/view/3.', 'note' => 'See https://example.org/help']])
            ->setLinks(['https://example.com/item-1'])
            ->setAssociations([['xref' => 'I12', 'relation' => 'Godfather'], ['xref' => 'I999', 'relation' => 'Witness']]);
        $person->getEvents()->first()?->setCitations([['source' => 'S2', 'page' => 'Act 7', 'note' => null], ['source' => 'S1', 'page' => 'Act 9', 'note' => 'Transcribed on the act', 'media' => 'O50'], ['source' => 'S1', 'page' => 'Act 10', 'note' => 'Kept on the sheet', 'media' => 'O51']]);
        $sources = ['S1' => new Source('S1')->setTitle('Parish register')->setPublication('Town archives'), 'S2' => new Source('S2')->setTitle('https://records.example.org/act/7')];
        $html = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => [], 'sources' => $sources, 'associates' => ['I12' => $this->person('I12')]]);

        $this->assertStringContainsString('Parish register, Town archives', $html);
        $this->assertStringContainsString('Read in the register', $html);
        $this->assertStringContainsString('Page 3', $html);
        $this->assertStringContainsString('<a href="https://records.example.org/act/7" rel="noreferrer noopener" target="_blank">records.example.org</a>', $html);
        $this->assertStringContainsString('Act 7', $html);
        $this->assertMatchesRegularExpression('#Page 3\s+· <a href="https://example.org/view/3"[^>]*>example.org</a>#', $html);
        $this->assertStringContainsString('See <a href="https://example.org/help"', $html);
        $this->assertStringContainsString('<strong>Autres sources</strong>', $html);
        $this->assertStringNotContainsString('id="sources"', $html);
        $this->assertStringContainsString('<a class="genealogy-citations__act" href="/genealogy_document/Records/item-50.jpg">Act 9</a>', $html);
        $this->assertStringNotContainsString('Parish register, Town archives · Act 9', $html);
        $this->assertStringNotContainsString('Transcribed on the act', $html);
        // A scan no thumbnail can be drawn of has no page to hold its transcription, which stays on the sheet
        $this->assertStringContainsString('Kept on the sheet', $html);
        $this->assertStringContainsString('Godfather : <a href="/genealogy_person/' . $this->uid('I12') . '"', $html);
        $this->assertStringNotContainsString('Witness', $html);
        $this->assertStringContainsString('>example.com</a>', $html);
    }

    // The block « My sheet »: the sheet and the tree of a tied member with the way to change it, the search and the choice otherwise, nothing for a visitor
    public function testTheMySheetBlock(): void
    {
        $render = function (?string $xref, array $query, bool $member = true, bool $headless = false): string {
            $twig = TestTwig::create(null, $this->entityManager);
            $twig->addGlobal('app', ['request' => new Request($query)]);
            $twig->addFunction(new TwigFunction('is_granted', static fn (): bool => $member));
            $twig->addGlobal('test_me', null !== $xref ? $this->person($xref) : null);

            return $twig->render('@c975LGenealogy/blocks/me.html.twig', ['block' => null, 'headless' => $headless]);
        };

        $tied = $render('I1', []);
        $this->assertStringContainsString('rattaché à la fiche de Louis MARTIN', $tied);
        $this->assertStringContainsString('href="/genealogy_person/' . $this->uid('I1') . '"', $tied);
        $this->assertStringContainsString('href="/genealogy_tree/' . $this->uid('I1') . '"', $tied);
        $this->assertStringContainsString('href="?changer=1#ma-fiche"', $tied);
        $this->assertStringContainsString('href="/item-me/' . $this->uid('I1') . '"', $tied);
        $this->assertStringContainsString('section-head', $tied);
        // Headless on its own page, whose title already names it
        $this->assertStringNotContainsString('section-head', $render('I1', [], true, true));

        $unlinked = $render(null, ['qui' => 'martin']);
        $this->assertStringContainsString('data-model="debounce(300)|query"', $unlinked);
        $this->assertStringContainsString('name="qui"', $unlinked);
        $this->assertStringContainsString('action="/genealogy_claim/"', $unlinked);
        $this->assertStringContainsString('value="' . $this->uid('I8') . '"', $unlinked);
        $this->assertStringContainsString('value="token-genealogy_claim"', $unlinked);
        $this->assertStringContainsString('administrateur', $unlinked);
        $this->assertStringContainsString('<a href="/contact">', $unlinked);

        $changing = $render('I1', ['changer' => '1']);
        $this->assertStringContainsString('name="changer" value="1"', $changing);
        $this->assertStringContainsString('Garder ce rattachement', $changing);

        $this->assertSame('', trim($render('I1', [], false)));
    }

    // The reliability page: the summary by generation, each ancestor linked to their sheet, the dates to check
    public function testTheReliabilityOfTheAncestors(): void
    {
        $html = TestTwig::create(null, $this->entityManager)->render('@c975LGenealogy/reliability/reliability.html.twig', ['person' => $this->person('I1')]);

        $this->assertStringContainsString('id="generation-2"', $html);
        $this->assertStringContainsString('/genealogy_person/' . $this->uid('I6'), $html);
        $this->assertStringContainsString('Dates à vérifier', $html);
    }

    // The kinship page: the tie named for the sex of the person, the common ancestors and the two lines, the search to compare with someone else; the search alone when nobody is chosen
    public function testTheKinshipOfTwoPeople(): void
    {
        $html = $this->twig->render('@c975LGenealogy/lineage/kinship.html.twig', ['person' => $this->person('I5'), 'other' => $this->person('I3'), 'query' => '']);

        $this->assertStringContainsString('Julie MARTIN est la tante de Hugo MARTIN.', $html);
        $this->assertStringContainsString('Degré de parenté en droit civil : 3', $html);
        $this->assertStringContainsString('La lignée de Hugo MARTIN', $html);
        $this->assertStringContainsString('href="/genealogy_person/' . $this->uid('I6') . '"', $html);
        $this->assertStringContainsString('action="/genealogy_kinship/' . $this->uid('I5') . '"', $html);

        $unrelated = $this->twig->render('@c975LGenealogy/lineage/kinship.html.twig', ['person' => $this->person('I2'), 'other' => $this->person('I7'), 'query' => '']);
        $this->assertStringContainsString('aucun lien de sang entre Claire BERNARD et Anne PETIT', $unrelated);

        $choosing = $this->twig->render('@c975LGenealogy/lineage/kinship.html.twig', ['person' => $this->person('I5'), 'other' => null, 'query' => 'petit']);
        $this->assertStringNotContainsString('genealogy-kinship__tie', $choosing);
        $this->assertStringContainsString('href="/genealogy_kinship/' . $this->uid('I5') . '/' . $this->uid('I7') . '"', $choosing);
    }

    // Relatives' unions, each with tie (half if one ancestor), drawing, PDF and proving records, or a sentence if none
    public function testTheUnionsOfRelatives(): void
    {
        $tree = $this->kinshipTree();
        $html = TestTwig::create(null, $tree)->render('@c975LGenealogy/lineage/implexes.html.twig');

        $this->assertSame(2, substr_count($html, 'Item EIGHT est le cousin germain de'));
        $this->assertSame(1, substr_count($html, 'Demi-parenté'));
        $this->assertStringContainsString('01/01/1900', $html);
        $this->assertSame(2, substr_count($html, '<svg class="genealogy-implex__drawing"'));
        $this->assertStringContainsString('href="/genealogy_implex_pdf/' . TestEntityManager::uidOf($tree, 'F8') . '" target="_blank"', $html);
        $this->assertStringContainsString('href="https://example.test/genealogy_person/' . TestEntityManager::uidOf($tree, 'I1') . '"', $html);
        $this->assertStringContainsString('Naissance de Item FIFTEEN, fille de Item SIX et de Item SIXTEEN', $html);
        $this->assertStringContainsString('Mariage de Item EIGHT et de Item FIFTEEN, 01/01/1900 :', $html);
        $this->assertStringContainsString('acte à trouver', $html);

        $none = $this->twig->render('@c975LGenealogy/lineage/implexes.html.twig');
        $this->assertStringContainsString('Aucune union de l&#039;arbre', $none);
    }

    // How the spouses of each union are related to the member reading, out of the cached union: never to a visitor, nor to the spouse themselves
    public function testTheUnionsOfRelativesTellTheMemberTheirTie(): void
    {
        $tree = $this->kinshipTree();
        $twig = TestTwig::create(null, $tree);
        $people = $tree->getRepository(Person::class);
        $twig->addGlobal('test_me', null);
        $this->assertStringNotContainsString('genealogy-person__kinship', $twig->render('@c975LGenealogy/lineage/implexes.html.twig'));

        $twig->addGlobal('test_me', $people->findOneBy(['xref' => 'I1']));
        $ancestor = $twig->render('@c975LGenealogy/lineage/implexes.html.twig');
        $this->assertStringContainsString('Votre lien avec Item FIFTEEN : ', $ancestor);
        $this->assertStringContainsString('<a href="/genealogy_kinship/' . TestEntityManager::uidOf($tree, 'I15') . '">voir le chemin</a>', $ancestor);
        $this->assertSame(2, substr_count($ancestor, 'Votre lien avec Item EIGHT : '));

        $twig->addGlobal('test_me', $people->findOneBy(['xref' => 'I8']));
        $spouse = $twig->render('@c975LGenealogy/lineage/implexes.html.twig');
        $this->assertStringNotContainsString('Votre lien avec Item EIGHT', $spouse);
        $this->assertStringContainsString('Votre lien avec Item FIFTEEN : ', $spouse);

        $twig->addGlobal('test_me', null);
        $this->assertStringNotContainsString('genealogy-person__kinship', $twig->render('@c975LGenealogy/lineage/implexes.html.twig'));
    }

    // The ancestor map: a point per birthplace, then the ancestors generation after generation with their place
    public function testTheAncestorMap(): void
    {
        $html = $this->twig->render('@c975LGenealogy/lineage/ancestor_map.html.twig', ['person' => $this->person('I1')]);

        $this->assertStringContainsString('ui-map', $html);
        $this->assertStringContainsString('3 ancêtre(s), génération(s) 2, 3, 4', $html);
        // Each place marked in the colour and number of its closest generation, each generation titled in its colour
        $this->assertStringContainsString('/genealogy_ancestor_pin/2', $html);
        $this->assertStringContainsString('genealogy-generation--3" id="generation-3"', $html);
        // Each generation folded on a line telling how many ancestors are known
        $this->assertSame(3, substr_count($html, '<details class="genealogy-ancestor-map__generation'));
        $this->assertStringNotContainsString('<details open', $html);
        $this->assertStringContainsString('2 connus sur 2', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringContainsString('id="generation-4"', $html);
        $this->assertStringNotContainsString('id="generation-1"', $html);
    }

    // The unions of relatives lead the member tied to the tree to the implexes of their own ancestors
    public function testTheUnionsOfRelativesLeadToTheMembersImplexes(): void
    {
        $this->twig->addGlobal('test_me', $this->person('I1'));

        $this->assertStringContainsString('href="/genealogy_ancestor_implexes/' . $this->uid('I1') . '"', $this->twig->render('@c975LGenealogy/lineage/implexes.html.twig'));
        $this->twig->addGlobal('test_me', $this->person('I2'));
        $this->assertStringNotContainsString('genealogy_ancestor_implexes', $this->twig->render('@c975LGenealogy/lineage/implexes.html.twig'));
    }

    public function testTheStatistics(): void
    {
        $html = $this->twig->render('@c975LGenealogy/directory/explore.html.twig', ['letters' => ['M'], 'places' => [], 'placeLetters' => []]);

        $this->assertStringContainsString('15 personne(s)', $html);
        $this->assertStringContainsString('1900–1999', $html);
        $this->assertStringContainsString('81,6', $html);
        $this->assertStringContainsString('href="/genealogy_surname/MARTIN"', $html);
        $this->assertStringContainsString('85 ans', $html);
    }

    public function testTheSearch(): void
    {
        $html = $this->twig->render('@c975LGenealogy/search/search.html.twig', ['query' => 'martin', 'people' => new PersonSearch($this->entityManager)->search('martin', 2), 'limit' => 2]);
        $this->assertStringContainsString('data-model="debounce(300)|query"', $html);

        $this->assertStringContainsString('Personnes trouvées (2)', $html);
        $this->assertStringContainsString('href="/genealogy_person/', $html);
        $this->assertStringContainsString('précisez la recherche', $html);
        $this->assertStringContainsString('Personne ne correspond', $this->twig->render('@c975LGenealogy/search/search.html.twig', ['query' => 'nobody', 'people' => [], 'limit' => 2]));
    }

    // The page to explore the tree: the search, the letters of the surnames, the places and the folders, a part left out when it holds nothing
    public function testTheExplorePage(): void
    {
        $places = new PlaceDirectory($this->entityManager)->all();
        $html = $this->twig->render('@c975LGenealogy/directory/explore.html.twig', ['letters' => ['M', 'P'], 'places' => $places, 'placeLetters' => array_keys(PlaceDirectory::letters($places))]);
        $this->assertStringContainsString('data-model="debounce(300)|query"', $html);
        $this->assertStringContainsString('#lettre-M">M</a>', $html);
        $this->assertStringContainsString('/genealogy_places/#lettre-G">G</a>', $html);
        $this->assertStringNotContainsString('genealogy_document_folder', $html);
        // The letters of the places above their map, seen without scrolling past it
        $this->assertLessThan(strpos($html, 'ui-map'), strpos($html, '/genealogy_places/#lettre-G'));

        $empty = $this->twig->render('@c975LGenealogy/directory/explore.html.twig', ['letters' => [], 'places' => [], 'placeLetters' => []]);
        $this->assertStringNotContainsString('genealogy-statistics', $empty);
        $this->assertStringNotContainsString('genealogy-surnames', $empty);
        $this->assertStringNotContainsString('genealogy-places', $empty);
    }

    // The agenda as a month calendar, every event of a day shown and told in full in its dialog, and the steps to subscribe on each device
    public function testTheAgenda(): void
    {
        $agendaView = new AgendaView(new TreeCalendar($this->entityManager, TestTwig::personUrls(), TestTwig::translator()));
        $today = new \DateTimeImmutable('2026-04-03');
        $render = fn (?string $subscription = 'https://example.test/agenda/token-1.ics', ?\DateTimeImmutable $chosen = null): string => $this->twig->render('@c975LGenealogy/calendar/agenda.html.twig', ['agenda' => $agendaView->of($today, $today, $chosen), 'today' => $today, 'subscription' => $subscription]);

        $month = $render();
        $this->assertStringContainsString('avril 2026', $month);
        $this->assertStringContainsString('genealogy-agenda__day--today', $month);
        // Nothing folded: the day is a card opening its own dialog, where the people lead to their sheet
        $this->assertStringNotContainsString('<details', $month);
        $this->assertSame(1, substr_count($month, 'commandfor="agenda-2026-04-03" command="show-modal"'));
        $this->assertSame(substr_count($month, '<dialog'), substr_count($month, 'command="show-modal"'));
        $this->assertStringContainsString('<a href="/genealogy_person/' . $this->uid('I8') . '">', explode('<dialog class="ui-dialog" id="agenda-2026-04-03"', $month)[1]);
        $this->assertSame(5, substr_count($month, '<ol>'));
        $this->assertStringContainsString('<li>Collez l&#039;adresse, puis validez.</li>', $month);
        $this->assertStringContainsString('value="https://example.test/agenda/token-1.ics"', $month);
        $this->assertStringNotContainsString('vue=', $month);
        $this->assertStringContainsString('genealogy-agenda__legend', $month);
        $this->assertStringContainsString('genealogy-event genealogy-event--birth genealogy-event--birt', $month);
        $this->assertStringNotContainsString('S\'abonner', $render(null));
        $this->assertStringNotContainsString('id="jour"', $month);
        $this->assertSame(1, substr_count($render(null, $today->modify('+2 days')), '<div id="jour" class="genealogy-agenda__day genealogy-agenda__day--chosen'));
    }

    // A line of a day: the sign's name for a screen reader, the place then the years since, the year told only where the dates of the people do not
    public function testTheEventsOfADay(): void
    {
        $birth = new Event('BIRT')->setDate(GedcomDate::parse('3 APR 1950'))->setPlace(new Place('Lyon'));
        $marriage = new Event('MARR')->setDate(GedcomDate::parse('3 APR 1975'));
        new Person('I778')->setName('Item', 'BIRTH')->replaceEvents([$birth]);
        $lines = fn (Event $event, int $year): string => (string) preg_replace('/\s+/', ' ', $this->twig->render('@c975LGenealogy/calendar/_events.html.twig', ['events' => [$event], 'year' => $year]));

        $told = $lines($birth, 2026);
        $this->assertStringContainsString('<ul class="genealogy-life__events genealogy-events">', $told);
        $this->assertStringContainsString('<span class="sr-only">Naissance</span>', $told);
        $this->assertStringContainsString('I778</span>', $told);
        $this->assertStringContainsString('<span class="genealogy-event__where">Lyon (il y a 76 ans)</span>', $told);
        $this->assertStringContainsString('Lyon (1950)</span>', $lines($birth, 1950));
        $this->assertStringContainsString('<span class="genealogy-event__where">1975, il y a 51 ans</span>', $lines($marriage, 2026));
    }

    // Today's block is drawn for members only, and not at all on a day without any event
    public function testTheTodayBlock(): void
    {
        $calendar = new TreeCalendar($this->entityManager, TestTwig::personUrls(), TestTwig::translator());
        $this->twig->addFunction(new TwigFunction('genealogy_today', static fn (): array => $calendar->of(4, 3)));
        $member = true;
        $this->twig->addFunction(new TwigFunction('is_granted', static function () use (&$member): bool {
            return $member;
        }));

        $today = $this->twig->render('@c975LGenealogy/blocks/today.html.twig', ['block' => null]);
        $this->assertStringContainsString('Aujourd&#039;hui dans la famille', $today);
        $this->assertSame(1, substr_count($today, '<article class="card box-shadow genealogy-today__card">'));
        $this->assertStringContainsString('<p class="genealogy-today__agenda"><a class="btn btn-primary" href="/genealogy_agenda/">', $today);
        $member = false;
        $this->assertSame('', trim($this->twig->render('@c975LGenealogy/blocks/today.html.twig', ['block' => null])));
    }

    // Missing sources: nearest generation as cards, no searched-in-vain mark, nothing for visitors or if complete, plus full page
    public function testTheMissingSourcesBlockAndSheet(): void
    {
        $person = $this->person('I8');
        $records = [
            ['key' => $this->uid('I8') . ':birth', 'kind' => 'birth', 'number' => 4, 'uid' => $this->uid('I8'), 'people' => [$person], 'event' => $person->getEvents()->first() ?: null, 'generation' => 3, 'tie' => ['relation' => 'grandparent', 'parameters' => []]],
            ['key' => $this->uid('F1') . ':marriage', 'kind' => 'marriage', 'number' => 4, 'uid' => $this->uid('F1'), 'people' => [$person, $this->person('I9')], 'event' => null, 'generation' => 3, 'tie' => ['relation' => 'grandparent', 'parameters' => []]],
        ];
        $granted = ['IS_AUTHENTICATED' => true, 'ROLE_EDITOR' => true];
        $this->twig->addFunction(new TwigFunction('is_granted', static function (string $role) use (&$granted): bool {
            return $granted[$role] ?? false;
        }));
        $this->twig->addFunction(new TwigFunction('config', static fn (): string => 'ROLE_EDITOR'));
        $this->twig->addGlobal('test_missing', ['generation' => 3, 'records' => $records]);
        $this->twig->addGlobal('test_missing_of', [$records[0]]);
        $this->twig->addGlobal('test_missing_generations', [['generation' => 3, 'records' => $records], ['generation' => 4, 'records' => [$records[0]]]]);
        $this->twig->addGlobal('test_me', $person);

        $block = $this->twig->render('@c975LGenealogy/blocks/missing_sources.html.twig', ['block' => null, 'title' => null, 'content' => '<div>Tell us</div>']);
        $this->assertStringNotContainsString('Génération', $block);
        $this->assertStringContainsString('<article class="card box-shadow genealogy-missing__record">', $block);
        $this->assertStringNotContainsString('Archives', $block);
        $this->assertStringContainsString('href="/genealogy_missing_source_tell/' . $this->uid('I8') . '/birth"', $block);
        $this->assertSame(2, substr_count($block, 'href="/genealogy_kinship/' . $this->uid('I8') . '"'));
        $this->assertStringContainsString('<p class="genealogy-missing__tie">Votre lien :', $block);
        $this->assertStringContainsString('<a class="genealogy-missing__all" href="/genealogy_missing_sources/">', $block);
        $this->assertStringContainsString('<span class="card-header__title">' . htmlspecialchars($person->getFullName() . ' & ' . $this->person('I9')->getFullName()) . '</span>', $block);
        $this->assertStringContainsString('<span class="card-header__aside">Mariage</span>', $block);
        $this->assertStringNotContainsString('Introuvable', $block);
        $granted['IS_AUTHENTICATED'] = false;
        $this->assertSame('', trim($this->twig->render('@c975LGenealogy/blocks/missing_sources.html.twig', ['block' => null])));

        $granted['IS_AUTHENTICATED'] = true;
        $sheet = $this->twig->render('@c975LGenealogy/person/show.html.twig', ['person' => $person, 'circle' => new FamilyCircle($this->entityManager)->of($person), 'facts' => []]);
        $this->assertStringContainsString('id="sources-manquantes"', $sheet);

        // The page, a section to each generation
        $page = $this->twig->render('@c975LGenealogy/missing/index.html.twig');
        $this->assertStringContainsString('id="generation-3"', $page);
        $this->assertStringContainsString('id="generation-4"', $page);
        $this->assertStringContainsString('Génération 4', $page);
        $this->assertStringNotContainsString('genealogy-missing__all', $page);

        // A member not linked to a sheet told so, never that nothing is missing
        $this->twig->addGlobal('test_me', null);
        $page = $this->twig->render('@c975LGenealogy/missing/index.html.twig');
        $this->assertStringContainsString('pas encore relié à votre fiche', $page);
        $this->assertStringNotContainsString('Aucun acte ne manque', $page);

        // A member linked to a sheet whose ancestors miss nothing told so
        $this->twig->addGlobal('test_me', $person);
        $this->twig->addGlobal('test_missing_generations', []);
        $this->assertStringContainsString('Aucun acte ne manque', $this->twig->render('@c975LGenealogy/missing/index.html.twig'));
    }

    // The documents, featured documents and saves blocks are drawn for members only, the saves not at all without any
    public function testTheDocumentBlocks(): void
    {
        $project = sys_get_temp_dir() . '/genealogy-blocks-' . bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($project . '/media/Records/item-1.jpg', 'record');
        $filesystem->dumpFile($project . '/exports/item.ged', str_repeat('s', 2048));
        $twig = TestTwig::create(new MediaFiles(new TestConfig(['genealogy-media-folder' => 'media', 'genealogy-exports-folder' => 'exports']), $project));
        $member = true;
        $twig->addFunction(new TwigFunction('is_granted', static function () use (&$member): bool {
            return $member;
        }));

        try {
            $documents = $twig->render('@c975LGenealogy/blocks/documents.html.twig', ['block' => null, 'title' => 'Browse', 'content' => '<div>Find a document<script>x</script></div>']);
            $this->assertStringContainsString('/genealogy_documents', $documents);
            $this->assertStringContainsString('data-model="debounce(300)|query"', $documents);
            $this->assertStringContainsString('<div class="genealogy-block__intro"><div>Find a document', $documents);
            $this->assertStringNotContainsString('<script>', $documents);
            $this->assertStringContainsString('href="/genealogy_document_folder/Records"', $documents);
            $this->assertStringNotContainsString('genealogy-document-folders', $twig->render('@c975LGenealogy/document/_folders.html.twig', ['folders' => []]));
            $featured = $twig->render('@c975LGenealogy/blocks/featured_documents.html.twig', ['block' => null, 'items' => [['path' => 'Records/item-1.jpg', 'label' => 'A record'], ['path' => 'Records/item-2.jpg', 'label' => null]]]);
            $this->assertStringContainsString('A record', $featured);
            $this->assertStringContainsString('item-2.jpg', $featured);
            $exports = $twig->render('@c975LGenealogy/blocks/exports.html.twig', ['block' => null]);
            $this->assertStringContainsString('/genealogy_export/item.ged', $exports);
            $this->assertStringContainsString('2 Ko', $exports);
            $this->assertStringContainsString('genealogy-export__format">GED<', $exports);
            $this->assertStringContainsString('Le format GEDCOM', $exports);
            $member = false;
            $this->assertSame('', trim($twig->render('@c975LGenealogy/blocks/exports.html.twig', ['block' => null])));
            $this->assertSame('', trim($twig->render('@c975LGenealogy/blocks/documents.html.twig', ['block' => null])));
        } finally {
            $filesystem->remove($project);
        }
    }
}
