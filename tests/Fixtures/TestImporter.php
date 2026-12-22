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
use c975L\GenealogyBundle\Gedcom\Duplicates;
use c975L\GenealogyBundle\Gedcom\FactDetector;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\HistoryRecorder;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Gedcom\RecordMatcher;
use c975L\GenealogyBundle\Service\TreeHistory;
use Doctrine\ORM\EntityManager;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The importer the tests share, with its history and its facts found as the bundle wires them, in French
final class TestImporter
{
    // The importer over this entity manager
    public static function create(EntityManager $entityManager, ConfigServiceInterface $configService): GedcomImporter
    {
        return new GedcomImporter(new GedcomParser(), new RecordMapper(), $entityManager, $configService, new HistoryRecorder($entityManager), self::factDetector($entityManager), new RecordMatcher(), TestEntityManager::uidBackfill($entityManager), new Duplicates($entityManager));
    }

    // The facts found as the bundle wires them
    public static function factDetector(EntityManager $entityManager): FactDetector
    {
        return new FactDetector($entityManager, TestTwig::translator(), new TreeHistory($entityManager, new TagAwareAdapter(new ArrayAdapter())), 'fr');
    }
}
