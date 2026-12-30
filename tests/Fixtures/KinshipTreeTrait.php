<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use Doctrine\ORM\EntityManager;

// The kinship tests' tree, imported for real: two unions of one husband, four generations, first cousins (F6) and half first cousins (F8) married
trait KinshipTreeTrait
{
    private function kinshipTree(string $file = 'kinship.ged'): EntityManager
    {
        $entityManager = TestEntityManager::create();
        $this->importer($entityManager)->import(__DIR__ . '/' . $file);
        $entityManager->clear();

        return $entityManager;
    }

    // The importer of the tests, writing into the entity manager given, its media folder named "Medias"
    private function importer(EntityManager $entityManager): GedcomImporter
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');

        return TestImporter::create($entityManager, $configService);
    }
}
