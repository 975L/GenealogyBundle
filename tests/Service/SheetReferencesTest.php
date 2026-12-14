<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Service\SheetReferences;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The sources a sheet cites, from the person, their events and their unions, a record tied without a source left out, and the people of its associations, by id
#[RequiresPhpExtension('pdo_sqlite')]
class SheetReferencesTest extends BookTestCase
{
    public function testTheSourcesAndAssociatesOfASheet(): void
    {
        foreach (['S1', 'S2', 'S3', 'S4'] as $xref) {
            $this->entityManager->persist(new Source($xref)->setTitle('Item ' . $xref));
        }
        $person = TestEntityManager::person($this->entityManager, 'I1');
        $person->setCitations([['source' => 'S1', 'page' => null, 'note' => null]])->setAssociations([['xref' => 'I8', 'relation' => null], ['xref' => 'I999', 'relation' => null]]);
        $event = $person->getEvents()->first();
        $this->assertInstanceOf(Event::class, $event);
        $event->setCitations([['source' => 'S2', 'page' => null, 'note' => null], ['source' => '', 'page' => 'Birth record', 'note' => null, 'scan' => true, 'media' => 'O1']]);
        $family = $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1']);
        $family?->setCitations([['source' => 'S3', 'page' => null, 'note' => null], ['source' => 'S9', 'page' => null, 'note' => null]]);
        $this->entityManager->flush();
        $references = new SheetReferences($this->entityManager);

        $sources = $references->sources($person, array_filter([$family]));
        ksort($sources);
        $this->assertSame(['S1', 'S2', 'S3'], array_keys($sources));
        $alone = $references->sources($person);
        ksort($alone);
        $this->assertSame(['S1', 'S2'], array_keys($alone));
        $this->assertSame(['I8'], array_keys($references->associates($person)));
    }
}
