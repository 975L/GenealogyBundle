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
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use Doctrine\ORM\EntityManager;

// The tree of the kinship tests imported for real: a couple and a second union of the husband, their lines down four generations, first cousins married (F6) and half first cousins married (F8); or another file of the fixtures
trait KinshipTreeTrait
{
    private function kinshipTree(string $file = 'kinship.ged'): EntityManager
    {
        $entityManager = TestEntityManager::create();
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');
        new GedcomImporter(new GedcomParser(), new RecordMapper(), $entityManager, $configService, TestTwig::translator())->import(__DIR__ . '/' . $file);
        $entityManager->clear();

        return $entityManager;
    }
}
