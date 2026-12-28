<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Book\BookDocuments;
use c975L\GenealogyBundle\Book\CoverSheet;
use c975L\GenealogyBundle\Book\PersonRecords;
use c975L\GenealogyBundle\Chart\AncestorImplexesPdf;
use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Chart\ImplexDrawing;
use c975L\GenealogyBundle\Chart\ImplexPdf;
use c975L\GenealogyBundle\Chart\PdfFooter;
use c975L\GenealogyBundle\Chart\PrintStyleInterface;
use c975L\GenealogyBundle\Chart\SheetPrinter;
use c975L\GenealogyBundle\Chart\TreePdf;
use c975L\GenealogyBundle\Chart\WheelPdf;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\DocumentUrlProviderInterface;
use c975L\GenealogyBundle\Link\PersonIntros;
use c975L\GenealogyBundle\Link\PersonLinks;
use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\GenealogyBundle\Link\PersonUrlProvider;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\AncestorReliability;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\SheetReferences;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Service\TreeStatistics;
use c975L\GenealogyBundle\Twig\ActExtension;
use c975L\GenealogyBundle\Twig\CalendarExtension;
use c975L\GenealogyBundle\Twig\ChartExtension;
use c975L\GenealogyBundle\Twig\Components\DocumentSearchComponent;
use c975L\GenealogyBundle\Twig\Components\PersonSearchComponent;
use c975L\GenealogyBundle\Twig\DocumentExtension;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use c975L\GenealogyBundle\Twig\HistoryExtension;
use c975L\GenealogyBundle\Twig\LineageExtension;
use c975L\GenealogyBundle\Twig\MediaExtension;
use c975L\GenealogyBundle\Twig\ReliabilityExtension;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use c975L\UiBundle\Service\QrCodeGenerator;
use c975L\UiBundle\Twig\LinkifyExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\UX\TwigComponent\ComponentAttributes;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extra\Cache\CacheExtension;
use Twig\Extra\Cache\CacheRuntime;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Runtime\EscaperRuntime;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// The bundle's templates rendered for real, in French, with the site's layout reduced to its content block and every route written "/route/arguments"
final class TestTwig
{
    // The wheel drawn in French, the records attesting its dates read in the tree given
    public static function wheelPdf(?EntityManagerInterface $entityManager = null, ?PersonUrlProviderInterface $personUrlProvider = null, ?DocumentUrlProviderInterface $documentUrlProvider = null, ?PrintStyleInterface $printStyle = null): WheelPdf
    {
        return new WheelPdf(self::translator(), self::sheetPrinter(), new EventActs($entityManager ?? TestEntityManager::create(), self::urlGenerator()), self::urlGenerator(), new DocumentName(self::translator()), $personUrlProvider ?? self::personUrls(), $documentUrlProvider, $printStyle);
    }

    // The trees drawn in French, the records attesting their dates read in the tree given
    public static function treePdf(?EntityManagerInterface $entityManager = null, ?PersonUrlProviderInterface $personUrlProvider = null, ?DocumentUrlProviderInterface $documentUrlProvider = null, ?PrintStyleInterface $printStyle = null): TreePdf
    {
        return new TreePdf(self::translator(), self::sheetPrinter(), new EventActs($entityManager ?? TestEntityManager::create(), self::urlGenerator()), self::urlGenerator(), new DocumentName(self::translator()), $personUrlProvider ?? self::personUrls(), $documentUrlProvider, $printStyle);
    }

    // A union of spouses related by blood drawn in French
    public static function implexPdf(?EntityManagerInterface $entityManager = null, ?PersonUrlProviderInterface $personUrlProvider = null, ?DocumentUrlProviderInterface $documentUrlProvider = null, ?PrintStyleInterface $printStyle = null): ImplexPdf
    {
        return new ImplexPdf(self::translator(), self::sheetPrinter(), self::implexDrawing($entityManager), new DocumentName(self::translator()), $personUrlProvider ?? self::personUrls(), $documentUrlProvider, $printStyle);
    }

    // The implexes of the ancestors of a person, their PDF being the HTML it is drawn from behind a PDF header
    public static function ancestorImplexesPdf(?EntityManagerInterface $entityManager = null, ?DocumentUrlProviderInterface $documentUrlProvider = null): AncestorImplexesPdf
    {
        return new AncestorImplexesPdf(self::create(null, $entityManager), self::pdfGenerator(), new DocumentName(self::translator()), self::pdfFooter(), self::personUrls(), self::personQrCode(), $documentUrlProvider);
    }

    // The cover sheet of a person, its PDF being the HTML it is drawn from behind a PDF header, its files read in the media given, the address of a sheet given by the provider of the bundle unless another is
    public static function coverSheet(EntityManagerInterface $entityManager, ?MediaFiles $mediaFiles = null, ?PersonUrlProviderInterface $personUrlProvider = null, ?DocumentUrlProviderInterface $documentUrlProvider = null): CoverSheet
    {
        $mediaFiles ??= new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none');

        return new CoverSheet(self::personRecords($entityManager), self::personQrCode(), $personUrlProvider ?? self::personUrls(), self::create($mediaFiles, $entityManager), self::pdfGenerator(), new DocumentName(self::translator()), self::pdfFooter(), $documentUrlProvider);
    }

    // The records held of the people of the tree given
    public static function personRecords(EntityManagerInterface $entityManager): PersonRecords
    {
        $mediaFiles = new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none');
        $documents = new BookDocuments($entityManager, new ThumbnailStore($mediaFiles, new TestFolders()), new DocumentLibrary($mediaFiles, new TranscriptionIndex($entityManager)), new SheetReferences($entityManager));

        return new PersonRecords($documents, new EventActs($entityManager, self::urlGenerator()));
    }

    // The printer of the charts in French, its footer naming no site
    public static function sheetPrinter(): SheetPrinter
    {
        return new SheetPrinter(self::translator(), self::pdfFooter(), self::personQrCode());
    }

    // The QR codes printed on the PDFs
    public static function personQrCode(): PersonQrCode
    {
        return new PersonQrCode(new QrCodeGenerator(new TagAwareAdapter(new ArrayAdapter())));
    }

    // The address of a sheet as the bundle gives it
    public static function personUrls(): PersonUrlProvider
    {
        return new PersonUrlProvider(self::urlGenerator());
    }

    // The footer of the PDFs in French, the site named when given
    public static function pdfFooter(string $site = '', string $locale = 'fr', string $timezone = 'UTC'): PdfFooter
    {
        return new PdfFooter(self::translator($locale), new TestConfig(['site-name' => $site, 'site-timezone' => $timezone, 'site-url' => '' === $site ? '' : 'https://' . $site]), new MockClock('2026-01-31 14:05', 'UTC'));
    }

    // A generator handing back the footer asked for, then the HTML, after a PDF signature
    private static function pdfGenerator(): PdfGeneratorInterface
    {
        return new class implements PdfGeneratorInterface {
            public function render(string $template, array $context = [], array $options = []): string
            {
                throw new \LogicException('Only HTML is drawn here.');
            }

            public function renderHtml(string $html, array $options = []): string
            {
                return "%PDF-1.4\n" . ($options['footer'] ?? '') . "\n" . $html;
            }
        };
    }

    // The drawing of a union of relatives and its records in French, the records read in the tree given
    public static function implexDrawing(?EntityManagerInterface $entityManager = null): ImplexDrawing
    {
        return new ImplexDrawing(self::translator(), new EventActs($entityManager ?? TestEntityManager::create(), self::urlGenerator()), self::urlGenerator());
    }

    public static function translator(string $locale = 'fr'): Translator
    {
        $root = \dirname(__DIR__, 2);
        $translator = new Translator($locale);
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', $root . '/translations/genealogy.' . $locale . '.xlf', $locale, 'genealogy');
        $translator->addResource('xlf', $root . '/translations/genealogy_book+intl-icu.' . $locale . '.xlf', $locale, 'genealogy_book+intl-icu');

        return $translator;
    }

    public static function urlGenerator(): UrlGeneratorInterface
    {
        return new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return (self::ABSOLUTE_URL === $referenceType ? 'https://example.test' : '') . '/' . $name . '/' . implode('/', $parameters);
            }

            public function setContext(\Symfony\Component\Routing\RequestContext $context): void
            {
            }

            public function getContext(): \Symfony\Component\Routing\RequestContext
            {
                return new \Symfony\Component\Routing\RequestContext();
            }
        };
    }

    // The documents and saves read from the media files given, from an empty project otherwise, and the reliability of the ancestors from the tree given
    public static function create(?MediaFiles $mediaFiles = null, ?EntityManagerInterface $entityManager = null): Environment
    {
        $mediaFiles ??= new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none');
        $root = \dirname(__DIR__, 2);
        $files = new FilesystemLoader();
        $files->addPath($root . '/templates', 'c975LGenealogy');
        $files->addPath($root . '/vendor/c975l/core-bundle/UiBundle/templates', 'c975LUi');
        $twig = new Environment(new ChainLoader([new ArrayLoader(['layout.html.twig' => '{% block content %}{% endblock %}', '@EasyAdmin/layout.html.twig' => '{% block content_title %}{% endblock %}{% block main %}{% endblock %}']), $files]), ['strict_variables' => true]);

        $translator = self::translator();
        $urlGenerator = self::urlGenerator();
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($urlGenerator));
        $twig->addExtension(new IntlExtension());
        $twig->addExtension(new CacheExtension());
        $twig->addExtension(new LinkifyExtension());
        $twig->addExtension(new AttributeExtension(GenealogyExtension::class));
        $twig->addExtension(new AttributeExtension(MediaExtension::class));
        $twig->addExtension(new AttributeExtension(DocumentExtension::class));
        $twig->addExtension(new AttributeExtension(ReliabilityExtension::class));
        $twig->addExtension(new AttributeExtension(ChartExtension::class));
        $twig->addExtension(new AttributeExtension(ActExtension::class));
        $twig->addExtension(new AttributeExtension(LineageExtension::class));
        $twig->addExtension(new AttributeExtension(HistoryExtension::class));
        $twig->addExtension(new AttributeExtension(PersonLinks::class));
        $twig->addExtension(new AttributeExtension(PersonIntros::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            CacheRuntime::class => static fn (): CacheRuntime => new CacheRuntime(new TagAwareAdapter(new ArrayAdapter())),
            PersonLinks::class => static fn (): PersonLinks => new PersonLinks([new TestLinkProvider()]),
            PersonIntros::class => static fn (): PersonIntros => new PersonIntros([new TestIntroProvider()]),
            GenealogyExtension::class => static fn (): GenealogyExtension => new GenealogyExtension($translator),
            MediaExtension::class => static fn (): MediaExtension => new MediaExtension($urlGenerator, new UriSigner('test-secret')),
            DocumentExtension::class => static fn (): DocumentExtension => new DocumentExtension($mediaFiles, $translator, new DocumentLibrary($mediaFiles, null !== $entityManager ? new TranscriptionIndex($entityManager) : null)),
            ChartExtension::class => static fn (): ChartExtension => new ChartExtension(new ChartCatalog(self::wheelPdf($entityManager), self::treePdf($entityManager), $entityManager ?? throw new \LogicException('No tree given to draw the wheel of.'), new TagAwareAdapter(new ArrayAdapter())), new ChartStore($entityManager, self::wheelPdf(), self::treePdf($entityManager), self::implexPdf(), self::ancestorImplexesPdf($entityManager), self::coverSheet($entityManager), $translator, new TestFolders(['prints' => sys_get_temp_dir() . '/c975l-genealogy-test-charts']), [new TestChartProvider(sys_get_temp_dir() . '/c975l-genealogy-test-charts')])),
            HistoryExtension::class => static fn (): HistoryExtension => new HistoryExtension(new TreeHistory($entityManager ?? throw new \LogicException('No tree given to read the history from.'), new TagAwareAdapter(new ArrayAdapter())), new GenealogyExtension($translator), new EventActs($entityManager, $urlGenerator)),
            ReliabilityExtension::class => static fn (): ReliabilityExtension => new ReliabilityExtension(new AncestorReliability($entityManager ?? throw new \LogicException('No tree given to read the reliability from.'))),
            ActExtension::class => static fn (): ActExtension => new ActExtension(new EventActs($entityManager ?? throw new \LogicException('No tree given to read the records from.'), $urlGenerator), $translator),
            LineageExtension::class => static fn (): LineageExtension => new LineageExtension(new Kinship($entityManager ?? throw new \LogicException('No tree given to read the kinship from.')), new AncestorPlaces($entityManager), new TreeStatistics($entityManager, $cache = new TagAwareAdapter(new ArrayAdapter())), $cache, new Implexes($entityManager), self::implexDrawing($entityManager)),
        ]));
        // UiBundle's map reduced to its list of places: which provider draws it is the site's, not what these pages are tested for
        $twig->addFunction(new TwigFunction('ui_map_settings', static fn (): array => ['usable' => false, 'provider' => '', 'settings' => [], 'needsConsent' => false]));
        $twig->addFunction(new TwigFunction('ui_map_points', static fn (array $points): array => array_values(array_filter($points, static fn (array $point): bool => isset($point['latitude'], $point['longitude'])))));
        $twig->addFunction(new TwigFunction('ui_map_place_url', static fn (array $point): string => (string) ($point['url'] ?? '')));
        $twig->addFunction(new TwigFunction('ui_map_diagnostic', static fn (): bool => false));
        $twig->addFunction(new TwigFunction('genealogy_event_people', TreeCalendar::people(...)));
        // The day a person was born, read in the tree the sheet is drawn from
        $twig->addFunction(new TwigFunction('genealogy_same_day', static fn (Person $person): array => new CalendarExtension(new TreeCalendar($entityManager ?? throw new \LogicException('No tree given to read the calendar from.'), self::personUrls(), $translator))->sameDay($person)));
        // The asset() of the site, a path read as it is given
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => '/' . $path));
        // UiBundle's Image:Zoom: no file of the site is on disk here, and its boolean props read as the site reads them
        $twig->addFunction(new TwigFunction('asset_exists', static fn (string $path): bool => false));
        $twig->addFilter(new TwigFilter('to_bool', static fn (mixed $value): bool => filter_var($value, FILTER_VALIDATE_BOOL)));
        // The people search component drawn from its own template, as the Live component's first render does, for a member
        $twig->addFunction(new TwigFunction('component', static function (string $name, array $props = []) use (&$twig, $entityManager, $mediaFiles): string {
            $granted = new class implements AuthorizationCheckerInterface {
                public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
                {
                    return true;
                }
            };
            // An anonymous component of the bundle (c975LGenealogy:Folder:Name), its props given to its template as they are
            if (3 === \count($parts = explode(':', $name))) {
                return $twig->render(\sprintf('@c975LGenealogy/components/%s/%s.html.twig', $parts[1], $parts[2]), $props);
            }
            $attributes = new ComponentAttributes([], $twig->getRuntime(EscaperRuntime::class));
            if ('c975LGenealogy:DocumentSearch' === $name) {
                $component = new DocumentSearchComponent(new DocumentLibrary($mediaFiles), $granted);
                foreach ($props as $prop => $value) {
                    $component->{$prop} = $value;
                }

                return $twig->render('@c975LGenealogy/components/DocumentSearch.html.twig', ['this' => $component, 'query' => $component->query, 'action' => $component->action, 'attributes' => $attributes]);
            }

            $component = new PersonSearchComponent(new PersonSearch($entityManager ?? throw new \LogicException('No tree given to search.')), $granted);
            $component->mount();
            foreach ($props as $prop => $value) {
                $component->{$prop} = $value;
            }

            return $twig->render('@c975LGenealogy/components/PersonSearch.html.twig', ['this' => $component, 'query' => $component->query, 'placeholder' => $component->placeholder, 'fieldId' => $component->fieldId, 'claim' => $component->claim, 'kinshipOf' => $component->kinshipOf, 'attributes' => $attributes]);
        }, ['is_safe' => ['html']]));
        // The records the member's ancestors miss, the globals test_missing (the nearest generation), test_missing_generations (all of them) and test_missing_of (those of the sheet), none otherwise
        $twig->addFunction(new TwigFunction('genealogy_missing_sources', static fn (): ?array => $twig->getGlobals()['test_missing'] ?? null));
        $twig->addFunction(new TwigFunction('genealogy_missing_generations', static fn (): array => $twig->getGlobals()['test_missing_generations'] ?? []));
        $twig->addFunction(new TwigFunction('genealogy_missing_sources_of', static fn (Person $person): array => $twig->getGlobals()['test_missing_of'] ?? []));
        $twig->addFunction(new TwigFunction('genealogy_contact_url', static fn (): string => '/contact'));
        // The member reading the page, the person set as the global test_me, nobody otherwise
        $twig->addFunction(new TwigFunction('genealogy_me', static fn (): ?Person => $twig->getGlobals()['test_me'] ?? null));
        // The invitation offered to an administrator, the address set as the global test_invitation_url, none otherwise
        $twig->addFunction(new TwigFunction('genealogy_invitation_url', static fn (Person $person): ?string => $twig->getGlobals()['test_invitation_url'] ?? null));
        // The report fold of UiBundle, the type and key it was asked for when the global test_report_open is set, nothing otherwise as on a site keeping reports closed
        $twig->addFunction(new TwigFunction('ui_report', static fn (string $type, string | int $key): string => ($twig->getGlobals()['test_report_open'] ?? false) ? '<details class="report-fold" data-report="' . $type . '/' . $key . '"></details>' : '', ['is_safe' => ['html']]));
        // The rich text of a block, sanitized by the site's HtmlSanitizer, stood for by the tags it keeps
        $twig->addFilter(new TwigFilter('sanitize_html', static fn (?string $html): string => strip_tags((string) $html, '<div><p><ul><li><strong><em><a><br>'), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-' . $id));
        $twig->addGlobal('app', ['request' => new Request()]);

        return $twig;
    }
}
