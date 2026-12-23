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
use c975L\GenealogyBundle\Link\PersonLinkProviderInterface;
use c975L\GenealogyBundle\Link\PersonLinks;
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
        private readonly PersonLinks $personLinks,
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
        return 'The site draws for each person a cover sheet to slip in front of their papers, an ancestor wheel and trees of their ancestors, descendants or both, as PDF members open from their sheet, with those the site itself adds, each drawn when first opened after an import and kept until the next one; an agent reads their addresses, and asks the whole preparation again after an update of the bundle changing how they are drawn, which the next scheduled run, within ten minutes, carries out by forgetting what was drawn.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_person_documents', 'Documents of a person', 'The addresses of what the site draws for a person, as the buttons of their sheet lead to them, for members signed in: their page (sheet), the cover sheet to slip in front of their papers, with the records held and those missing (cover_sheet), the ancestor wheel (wheel), the trees of their ancestors, descendants or both (ascendants, descendants, sablier) when they hold more than the person, the A4 sheets of a chart too large for one page (wheel_a4, ascendants_a4...), how far their ancestors fold onto themselves when they have a parent (implexes), the interactive tree around them (tree), their ancestor wheel on the site when they have a parent (wheel_online), the whole tree in 3D around them (tree_3d), the map of their ancestors when they have a parent (ancestor_map), what the site itself adds, by keys of its own, and a zip of all these PDF (zip); then when each PDF already drawn was drawn (drawn, ISO 8601 by the same keys), the buttons of the sheet showing it.', $this->documents(...));
        yield new McpTool('genealogy_prepare', 'Prepare everything again', 'Asks the scheduled preparation to forget what the pages kept of the tree and the charts drawn before, each drawn again when next opened, and to draw the missing thumbnails, as "c975l:genealogy:prepare --all" does by hand: to run once after an update of the bundle changing how they are drawn. Carried out by the next scheduled run, within ten minutes; one asked while a preparation runs waits for the next. Returns whether a preparation is running now.', $this->prepare(...), true);
    }

    // The addresses of the documents of a person, a chart they would not add to left out, and when the PDF already drawn were
    /** @return array{uid: string, xref: string, name: string, documents: array<string, string>, drawn: array<string, string>} */
    public function documents(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $person = $this->person($xref);
        $uid = $person->getUid();
        $documents = ['sheet' => $this->url('genealogy_person', $uid)];
        foreach ($this->chartStore->added() as $chart) {
            $documents[$chart->key] = $this->url($chart->route, $uid);
        }
        foreach ($this->chartCatalog->of($person) as $chart => $sheets) {
            if (null === $sheets) {
                continue;
            }
            if (isset(self::SINGLE[$chart])) {
                [$key, $route] = self::SINGLE[$chart];
                $documents[$key] = $this->url($route, $uid);
                continue;
            }
            $wheel = ChartStore::WHEEL === $chart;
            $key = $wheel ? 'wheel' : $chart;
            $documents[$key] = $this->url($wheel ? 'genealogy_chart_wheel' : 'genealogy_chart_tree', $uid, $wheel ? [] : ['kind' => $chart]);
            if ($sheets) {
                $documents[$key . '_a4'] = $this->url($wheel ? 'genealogy_chart_wheel_sheets' : 'genealogy_chart_tree_sheets', $uid, $wheel ? [] : ['kind' => $chart]);
            }
        }
        $documents['tree'] = $this->url('genealogy_tree', $uid);
        $documents['tree_3d'] = $this->url('genealogy_tree_3d', $uid);
        if (null !== $person->getFather() || null !== $person->getMother()) {
            $documents['wheel_online'] = $this->url('genealogy_wheel', $uid);
            $documents['ancestor_map'] = $this->url('genealogy_ancestor_map', $uid);
        }
        foreach ($this->personLinks->of(PersonLinkProviderInterface::ONLINE, $person) as $link) {
            $documents[$link->key] = $link->url;
        }
        $documents['zip'] = $this->url('genealogy_chart_archive', $uid);

        return ['uid' => $uid, 'xref' => $person->getReference(), 'name' => $person->getFullName(), 'documents' => $documents, 'drawn' => $this->drawn($uid)];
    }

    // When each PDF already drawn was, by the keys of the documents: the charts with their A4 sheets as wheel_a4..., those of the application by their own key
    /** @return array<string, string> */
    private function drawn(string $uid): array
    {
        $keys = [];
        foreach ($this->chartStore->added() as $chart) {
            $keys[$chart->kind] = $chart->key;
        }
        $drawn = [];
        foreach ($this->chartStore->drawn($uid) as $kind => $date) {
            $drawn[$keys[$kind] ?? str_replace([ChartStore::COVER_SHEET, ChartStore::WHEEL, ChartStore::SHEETS], ['cover_sheet', 'wheel', '_a4'], $kind)] = $date->format(\DateTimeInterface::ATOM);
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
    private function url(string $route, string $uid, array $parameters = []): string
    {
        return $this->urlGenerator->generate($route, ['uid' => $uid] + $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
