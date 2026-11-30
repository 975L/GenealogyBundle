<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Twig\GenealogyExtension;
use c975L\GenealogyBundle\Twig\MediaExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extra\Cache\CacheExtension;
use Twig\Extra\Cache\CacheRuntime;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

// The bundle's templates rendered for real, in French, with the site's layout reduced to its content block and every route written "/route/arguments"
final class TestTwig
{
    public static function translator(): Translator
    {
        $root = \dirname(__DIR__, 2);
        $translator = new Translator('fr');
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', $root . '/translations/genealogy.fr.xlf', 'fr', 'genealogy');
        $translator->addResource('xlf', $root . '/translations/genealogy_book+intl-icu.fr.xlf', 'fr', 'genealogy_book+intl-icu');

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

    public static function create(): Environment
    {
        $root = \dirname(__DIR__, 2);
        $files = new FilesystemLoader();
        $files->addPath($root . '/templates', 'c975LGenealogy');
        $files->addPath($root . '/vendor/c975l/core-bundle/UiBundle/templates', 'c975LUi');
        $twig = new Environment(new ChainLoader([new ArrayLoader(['layout.html.twig' => '{% block content %}{% endblock %}']), $files]), ['strict_variables' => true]);

        $translator = self::translator();
        $urlGenerator = self::urlGenerator();
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($urlGenerator));
        $twig->addExtension(new IntlExtension());
        $twig->addExtension(new CacheExtension());
        $twig->addExtension(new AttributeExtension(GenealogyExtension::class));
        $twig->addExtension(new AttributeExtension(MediaExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            CacheRuntime::class => static fn (): CacheRuntime => new CacheRuntime(new TagAwareAdapter(new ArrayAdapter())),
            GenealogyExtension::class => static fn (): GenealogyExtension => new GenealogyExtension($translator),
            MediaExtension::class => static fn (): MediaExtension => new MediaExtension($urlGenerator, new UriSigner('test-secret')),
        ]));
        // UiBundle's map reduced to its list of places: which provider draws it is the site's, not what these pages are tested for
        $twig->addFunction(new TwigFunction('ui_map_settings', static fn (): array => ['usable' => false, 'provider' => '', 'settings' => [], 'needsConsent' => false]));
        $twig->addFunction(new TwigFunction('ui_map_points', static fn (array $points): array => array_values(array_filter($points, static fn (array $point): bool => isset($point['latitude'], $point['longitude'])))));
        $twig->addFunction(new TwigFunction('ui_map_place_url', static fn (array $point): string => (string) ($point['url'] ?? '')));
        $twig->addFunction(new TwigFunction('ui_map_diagnostic', static fn (): bool => false));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-' . $id));
        $twig->addGlobal('app', ['request' => new Request()]);

        return $twig;
    }
}
