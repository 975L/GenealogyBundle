<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// Every word found, in any order, whatever its accents or case, in name order
#[RequiresPhpExtension('pdo_sqlite')]
class PersonSearchTest extends BookTestCase
{
    public function testWordsAreFoundInAnyOrderWithoutAccents(): void
    {
        $search = new PersonSearch($this->entityManager);
        $xrefs = static fn (array $people): array => array_map(static fn (Person $person): string => $person->getXref(), $people);

        $this->assertSame(['I12'], $xrefs($search->search('emile martin')));
        $this->assertSame(['I12'], $xrefs($search->search('MARTIN Émile')));
        $this->assertSame(['I8'], $xrefs($search->search('i8')));
        // By another name of theirs, a word of each name found together
        $this->assertSame(['I9'], $xrefs($search->search('mariette marie')));
        $this->assertCount(2, $search->search('martin', 2));
        $this->assertSame([], $search->search(' , '));
        $this->assertSame([], $search->search('nobody'));
    }

    // Someone numbered otherwise by a later import is found by the id written on their papers as by their new one
    public function testTheIdOnThePapersStillFindsThePerson(): void
    {
        $uid = $this->uid('I8');
        TestEntityManager::person($this->entityManager, 'I8')->setXref('I808');
        $this->entityManager->flush();
        $search = new PersonSearch($this->entityManager);

        foreach (['i8', 'I808'] as $id) {
            $this->assertSame([$uid], array_map(static fn (Person $person): string => $person->getUid(), $search->search($id)));
        }
    }
}
