<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\UiBundle\Service\PdfFooterLogo;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The line at the bottom of every PDF the bundle draws: the file's name, the page and the page count, the day and time it was drawn, and the site that generated it, its logo before its name
class PdfFooter
{
    // Who generated the file when the site states no name
    public const string FALLBACK = 'c975L/GenealogyBundle';

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ConfigServiceInterface $configService,
        private readonly ClockInterface $clock,
    ) {
    }

    // "SampleJohn-Wheel-I1.pdf · page 1 / 3 · generated on 1/31/26, 2:05 PM (Paris time) by {logo} catalog.example", the page and count given as numbers or as placeholders an HTML engine fills, the logo always a placeholder left to who draws the page
    public function text(string $name, int | string $page, int | string $pages): string
    {
        return $this->translator->trans('chart.footer', [
            '%name%' => $name,
            '%page%' => $page,
            '%pages%' => $pages,
            '%date%' => $this->now(),
            '%site%' => PdfFooterLogo::MARKER . ' ' . (trim((string) $this->configService->get('site-name')) ?: self::FALLBACK),
        ], 'genealogy');
    }

    // The address the site's name leads to, empty when the site states none
    public function url(): string
    {
        return trim((string) $this->configService->get('site-url'));
    }

    // The day and time in the language read, at the hour of the site's "site-timezone" and naming it, PHP's standing in for an unknown one, the narrow space English puts before AM and PM missing from the standard fonts of a PDF
    private function now(): string
    {
        $timezone = $this->configService->get('site-timezone');
        $timezone = \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : date_default_timezone_get();
        $now = $this->clock->now();
        $formatter = new \IntlDateFormatter($this->translator->getLocale(), \IntlDateFormatter::SHORT, \IntlDateFormatter::SHORT, $timezone);
        $date = str_replace("\u{202F}", ' ', (string) $formatter->format($now));

        // UTC and its like are named after no city
        if (!str_contains($timezone, '/')) {
            return $date . ' ' . $timezone;
        }

        $formatter->setPattern('VVV');
        $city = (string) $formatter->format($now);
        $key = 1 === preg_match('/^[AEIOUÉÎ]/u', $city) ? 'chart.footer_zone_vowel' : 'chart.footer_zone';

        return $date . ' (' . $this->translator->trans($key, ['%city%' => $city], 'genealogy') . ')';
    }
}
