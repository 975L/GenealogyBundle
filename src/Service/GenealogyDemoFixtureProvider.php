<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\HistoryRecorder;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\UiBundle\Contract\DemoFixtureProviderInterface;

// The demo's tree: a fictional family over four generations, read from the GEDCOM shipped beside the configuration the way a real one is imported, so that the person pages, the wheel and the book have someone to show
class GenealogyDemoFixtureProvider implements DemoFixtureProviderInterface
{
    // The demo GEDCOM, fictional people in real towns
    public const string TREE = __DIR__ . '/../../config/demo/tree.ged';

    public function __construct(
        private readonly GedcomParser $gedcomParser,
        private readonly RecordMapper $recordMapper,
    ) {
    }

    // The places first, then the people and the families, their events riding along: one flush takes them all, whatever points to what
    public function getDemoFixtures(): iterable
    {
        $records = $this->gedcomParser->parseFile(self::TREE);
        $people = [];
        foreach (array_keys($records['INDI'] ?? []) as $xref) {
            $people[$xref] = new Person((string) $xref);
        }

        $families = [];
        foreach (array_keys($records['FAM'] ?? []) as $xref) {
            $families[$xref] = new Family((string) $xref);
        }

        $this->recordMapper->start($records['NOTE'] ?? [], '');
        foreach ($records['INDI'] ?? [] as $xref => $node) {
            $this->recordMapper->mapPerson($people[$xref], $node, $families, []);
        }

        foreach ($records['FAM'] ?? [] as $xref => $node) {
            $this->recordMapper->mapFamily($families[$xref], $node, $people, []);
        }

        yield from $this->recordMapper->getPlaces();
        yield from array_values($people);
        yield from array_values($families);

        // The history the import of this tree would have written, for the sheets and the cursor of the wheel and of the tree
        yield from HistoryRecorder::initial($records, array_map(static fn (Person | Family $record): string => $record->getUid(), $people + $families));

        // A fact written on the site about the founder of the line, shown on his sheet
        yield new Fact()->setDate(new \DateTimeImmutable('2026-01-15'))->setPerson('Émile MARTIN')->setUid($people['I12']->getUid())->setContent('Ran the village forge for forty years and taught the trade to his son.');
    }
}
