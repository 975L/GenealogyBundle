<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Mcp\McpToolProviderInterface;
use c975L\GenealogyBundle\Chart\ChartCatalog;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Service\PreparationRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// The documents the site draws for a person, given by their addresses as the buttons of the sheet lead to them, and the whole preparation of them asked for after an update of the bundle
class PrintMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    // The documents never printed on A4 sheets, their key and their route
    private const array SINGLE = [ChartStore::IMPLEXES => ['implexes', 'genealogy_ancestor_implexes'], ChartStore::COVER_SHEET => ['cover_sheet', 'genealogy_cover_sheet']];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChartCatalog $chartCatalog,
        private readonly ChartStore $chartStore,
        private readonly PreparationRequest $preparationRequest,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'genealogy_print';
    }

    public function getMcpInstructions(): string
    {
        return 'The site draws for each person a book opening with their full sheet (sources, photos, records with their transcriptions), a cover sheet to slip in front of their papers, an ancestor wheel and trees of their ancestors, descendants or both, as PDF members open from their sheet, each drawn ahead after an import by the scheduled preparation; an agent reads their addresses, and asks the whole preparation again after an update of the bundle changing how they are drawn, which the next scheduled run, within ten minutes, carries out over a few hours.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_person_documents', 'Documents of a person', 'The addresses of what the site draws for a person, as the buttons of their sheet lead to them, for members signed in: their page (sheet), the book opening with their sheet (book), the cover sheet to slip in front of their papers, with the records held and those missing (cover_sheet), the ancestor wheel (wheel), the trees of their ancestors, descendants or both (ascendants, descendants, sablier) when they hold more than the person, the A4 sheets of a chart too large for one page (wheel_a4, ascendants_a4...), how far their ancestors fold onto themselves when they have a parent (implexes), the interactive tree around them (tree), their ancestor wheel on the site when they have a parent (wheel_online), the whole tree in 3D around them (tree_3d), the map of their ancestors when they have a parent (ancestor_map), and a zip of all these PDF with the book once drawn (zip); then when each PDF already drawn was drawn (drawn, ISO 8601 by the same keys), the buttons of the sheet showing it.', $this->documents(...));
        yield new McpTool('genealogy_prepare', 'Prepare everything again', 'Asks the scheduled preparation to draw again the thumbnails, books, cover sheets, wheels, trees, implexes and previews of every person, as "c975l:genealogy:prepare --all" does by hand: to run once after an update of the bundle changing how they are drawn. Carried out by the next scheduled run, within ten minutes, over a few hours; one asked while a preparation runs waits for the next. Returns whether a preparation is running now.', $this->prepare(...), true);
    }

    // The addresses of the documents of a person, a chart they would not add to left out, and when the PDF already drawn were
    /** @return array{xref: string, name: string, documents: array<string, string>, drawn: array<string, string>} */
    public function documents(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $person = $this->person($xref);
        $documents = [
            'sheet' => $this->url('genealogy_person', $xref),
            'book' => $this->url('genealogy_book', $xref),
        ];
        foreach ($this->chartCatalog->of($person) as $chart => $sheets) {
            if (null === $sheets) {
                continue;
            }
            if (isset(self::SINGLE[$chart])) {
                [$key, $route] = self::SINGLE[$chart];
                $documents[$key] = $this->url($route, $xref);
                continue;
            }
            $wheel = ChartStore::WHEEL === $chart;
            $key = $wheel ? 'wheel' : $chart;
            $documents[$key] = $this->url($wheel ? 'genealogy_chart_wheel' : 'genealogy_chart_tree', $xref, $wheel ? [] : ['kind' => $chart]);
            if ($sheets) {
                $documents[$key . '_a4'] = $this->url($wheel ? 'genealogy_chart_wheel_sheets' : 'genealogy_chart_tree_sheets', $xref, $wheel ? [] : ['kind' => $chart]);
            }
        }
        $documents['tree'] = $this->url('genealogy_tree', $xref);
        $documents['tree_3d'] = $this->url('genealogy_tree_3d', $xref);
        if (null !== $person->getFather() || null !== $person->getMother()) {
            $documents['wheel_online'] = $this->url('genealogy_wheel', $xref);
            $documents['ancestor_map'] = $this->url('genealogy_ancestor_map', $xref);
        }
        $documents['zip'] = $this->url('genealogy_chart_archive', $xref);

        return ['xref' => $xref, 'name' => $person->getFullName(), 'documents' => $documents, 'drawn' => $this->drawn($xref)];
    }

    // When each PDF already drawn was, by the keys of the documents: the book as is, the charts with their A4 sheets as wheel_a4...
    /** @return array<string, string> */
    private function drawn(string $xref): array
    {
        $drawn = [];
        foreach ($this->chartStore->drawn($xref) as $kind => $date) {
            $drawn[str_replace([ChartStore::BOOK, ChartStore::COVER_SHEET, ChartStore::WHEEL, ChartStore::SHEETS], ['book', 'cover_sheet', 'wheel', '_a4'], $kind)] = $date->format(\DateTimeInterface::ATOM);
        }

        return $drawn;
    }

    // The whole preparation asked for the next scheduled run
    /** @return array{asked: true, running: bool} */
    public function prepare(): array
    {
        $this->guard->role('site-role-admin', 'This account may not prepare the documents.');
        $this->preparationRequest->ask();

        return ['asked' => true, 'running' => $this->preparationRequest->isRunning()];
    }

    // The absolute address of a page of the person
    /** @param array<string, string> $parameters */
    private function url(string $route, string $xref, array $parameters = []): string
    {
        return $this->urlGenerator->generate($route, ['xref' => $xref] + $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
