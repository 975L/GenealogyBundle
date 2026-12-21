<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Entity\Person;
use Twig\Attribute\AsTwigFunction;

// Whether the wheel or a tree of a person is worth drawing and whether it needs A4 sheets, their buttons left out otherwise (see ChartCatalog), when each PDF was drawn, the charts the application lists, and the version of the drawings their previews are asked for under
class ChartExtension
{
    public function __construct(
        private readonly ChartCatalog $chartCatalog,
        private readonly ChartStore $chartStore,
    ) {
    }

    #[AsTwigFunction('genealogy_chart_version')]
    public function chartVersion(): string
    {
        return $this->chartStore->fingerprint();
    }

    #[AsTwigFunction('genealogy_chart_shown')]
    public function chartShown(Person $person, string $chart): bool
    {
        return $this->chartCatalog->shown($person, $chart);
    }

    #[AsTwigFunction('genealogy_chart_needs_sheets')]
    public function chartNeedsSheets(Person $person, string $chart): bool
    {
        return $this->chartCatalog->needsSheets($person, $chart);
    }

    /** @return array<string, \DateTimeImmutable> */
    #[AsTwigFunction('genealogy_pdf_dates')]
    public function pdfDates(Person $person, ?string $version = null): array
    {
        return $this->chartStore->drawn($person->getUid(), $version);
    }

    // The charts the application lists on the sheet, before the bundle's
    /** @return list<PersonChart> */
    #[AsTwigFunction('genealogy_listed_charts')]
    public function listedCharts(): array
    {
        return array_values(array_filter($this->chartStore->added(), static fn (PersonChart $chart): bool => $chart->listed));
    }

    #[AsTwigFunction('genealogy_wheel_needs_sheets')]
    public function needsSheets(Person $person): bool
    {
        return $this->chartCatalog->needsSheets($person, ChartStore::WHEEL);
    }
}
