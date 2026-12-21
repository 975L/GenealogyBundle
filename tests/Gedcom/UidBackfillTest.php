<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\ConfigBundle\Entity\Invitation;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Gedcom\UidBackfill;
use c975L\GenealogyBundle\Service\PersonInvitationTarget;
use c975L\GenealogyBundle\Service\PersonReportTargetProvider;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\UiBundle\Entity\Report;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// A tree imported before uids is given them once, the ids the other tables held turned into these uids
#[RequiresPhpExtension('pdo_sqlite')]
class UidBackfillTest extends TestCase
{
    use KinshipTreeTrait;

    // The ids held become uids, a value that is no id of the tree staying as it is, and a second run changes nothing
    public function testTheIdsHeldBecomeUids(): void
    {
        $entityManager = $this->kinshipTree();
        foreach ([Person::class, Family::class] as $class) {
            $entityManager->createQuery('UPDATE ' . $class . ' r SET r.uid = NULL')->execute();
        }
        // The invitations and reports of the site, tied to a person or to another thing
        TestEntityManager::withSiteTables($entityManager);
        $connection = $entityManager->getConnection();
        $connection->executeStatement("INSERT INTO site_report (id, ownerType, ownerKey) VALUES (1, ?, 'I1'), (2, 'page', 'I1')", [PersonReportTargetProvider::TYPE]);
        $entityManager->persist(new Invitation()->setEmail('item-1@example.com')->setTokenHash('item-1')->tieTo(PersonInvitationTarget::KEY, 'I1', 'Item'));
        $entityManager->persist(new Invitation()->setEmail('item-2@example.com')->setTokenHash('item-2')->tieTo('catalog', 'I1', 'Item'));
        $entityManager->persist(new UnfoundRecord('I1', 'birth', 'Item'));
        $entityManager->persist(new UnfoundRecord('I999', 'birth', 'Gone'));
        $entityManager->flush();
        $entityManager->clear();
        $backfill = TestEntityManager::uidBackfill($entityManager);

        $backfill->run();
        $entityManager->clear();
        $uid = TestEntityManager::uidOf($entityManager, 'I1');

        $this->assertTrue(Person::isUid($uid));
        $this->assertSame(0, $entityManager->getRepository(Person::class)->count(['uid' => null]));
        $this->assertSame(0, $entityManager->getRepository(Family::class)->count(['uid' => null]));
        $this->assertSame(['I999', $uid], array_map(static fn (UnfoundRecord $record): string => $record->getUid(), $entityManager->getRepository(UnfoundRecord::class)->findBy([], ['uid' => \SortDirection::Descending])));
        $this->assertSame([$uid, 'I1'], array_map(static fn (Invitation $invitation): ?string => $invitation->getReference(), $entityManager->getRepository(Invitation::class)->findBy([], ['id' => \SortDirection::Ascending])));
        $this->assertSame([$uid, 'I1'], $connection->fetchFirstColumn('SELECT ownerKey FROM site_report ORDER BY id'));

        $backfill->run();
        $entityManager->clear();
        $this->assertSame($uid, TestEntityManager::uidOf($entityManager, 'I1'));
    }

    // The tables of the site living in another database than the tree are converted there, through the manager mapping them
    public function testTheTablesOfAnotherDatabaseAreConvertedThere(): void
    {
        $entityManager = $this->kinshipTree();
        $entityManager->createQuery('UPDATE ' . Person::class . ' p SET p.uid = NULL')->execute();
        $site = TestEntityManager::create();
        TestEntityManager::withSiteTables($site);
        $site->persist(new Invitation()->setEmail('item-1@example.com')->setTokenHash('item-1')->tieTo(PersonInvitationTarget::KEY, 'I1', 'Item'));
        $site->flush();
        $site->getConnection()->executeStatement("INSERT INTO site_report (id, ownerType, ownerKey) VALUES (1, ?, 'I1')", [PersonReportTargetProvider::TYPE]);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturnCallback(static fn (string $class): object => \in_array($class, [Invitation::class, Report::class], true) ? $site : $entityManager);

        new UidBackfill($entityManager, $registry)->run();
        $site->clear();
        $uid = TestEntityManager::uidOf($entityManager, 'I1');

        $this->assertSame($uid, $site->getRepository(Invitation::class)->findOneBy([])?->getReference());
        $this->assertSame($uid, $site->getConnection()->fetchOne('SELECT ownerKey FROM site_report'));
    }
}
