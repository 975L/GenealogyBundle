<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\ConfigBundle\Entity\Invitation;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Duplicate;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Service\PersonInvitationTarget;
use c975L\GenealogyBundle\Service\PersonReportTargetProvider;
use c975L\UiBundle\Entity\Report;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

// Gives their uid to the people and unions imported before uids existed, then turns the ids the other tables held for them into these uids where they are, once: a tree already holding its uids is left as it is
class UidBackfill
{
    // The columns holding the id of a person or a union, by entity, field and the condition keeping the rows that point to the tree
    private const array REFERENCES = [
        [Account::class, 'uid', null, null],
        [Fact::class, 'uid', null, null],
        [UnfoundRecord::class, 'uid', null, null],
        [Duplicate::class, 'uid', null, null],
        [Duplicate::class, 'otherUid', null, null],
        [HistoryEntry::class, 'uid', null, null],
        [Invitation::class, 'reference', 'target', PersonInvitationTarget::KEY],
        [Report::class, 'ownerKey', 'ownerType', PersonReportTargetProvider::TYPE],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ManagerRegistry $registry,
    ) {
    }

    // Runs the backfill in one transaction of the tree, the tables of another database converted in one of their own nested in it; true when it gave any
    public function run(): bool
    {
        return $this->entityManager->wrapInTransaction(function (): bool {
            $uids = $this->give(Person::class) + $this->give(Family::class);
            if ([] === $uids) {
                return false;
            }
            $this->move($uids);

            return true;
        });
    }

    // Turns the ids every column referring to a person or a union holds into the ones given, each table by the manager mapping its class (ImportChecks gives a person back a former uid this way)
    /** @param array<string, string> $uids */
    public function move(array $uids): void
    {
        foreach (self::REFERENCES as [$class, $field, $where, $value]) {
            $manager = $this->registry->getManagerForClass($class);
            if (!$manager instanceof EntityManagerInterface) {
                throw new \LogicException(sprintf('No entity manager maps %s.', $class));
            }
            $manager->wrapInTransaction(fn () => $this->convert($manager, $uids, $class, $field, $where, $value));
        }
    }

    // Gives a uid to the records of that kind still without one, returning them by the id they had in the file
    /**
     * @param class-string<Person|Family> $class
     *
     * @return array<string, string>
     */
    private function give(string $class): array
    {
        /** @var list<array{id: int, xref: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('r.id', 'r.xref')->from($class, 'r')->where('r.uid IS NULL')
            ->getQuery()->getArrayResult();

        $uids = [];
        foreach ($rows as $row) {
            $uid = Person::newUid();
            // A row a concurrent run gave its uid meanwhile keeps that one
            $given = $this->entityManager->createQueryBuilder()
                ->update($class, 'r')->set('r.uid', ':uid')->where('r.id = :id')->andWhere('r.uid IS NULL')
                ->setParameter('uid', $uid)->setParameter('id', $row['id'])
                ->getQuery()->execute();
            if (1 === $given) {
                $uids[$row['xref']] = $uid;
            }
        }

        return $uids;
    }

    // Turns the ids one column holds into the uids given, a value which is no id of the tree, a media or a person long gone, staying as it is
    /**
     * @param array<string, string> $uids
     * @param class-string          $class
     */
    private function convert(EntityManagerInterface $manager, array $uids, string $class, string $field, ?string $where, ?string $value): void
    {
        $query = $manager->createQueryBuilder()->select('DISTINCT r.' . $field)->from($class, 'r');
        if (null !== $where) {
            $query->where('r.' . $where . ' = :value')->setParameter('value', $value);
        }

        foreach ($query->getQuery()->getSingleColumnResult() as $xref) {
            if (!isset($uids[(string) $xref])) {
                continue;
            }
            $update = $manager->createQueryBuilder()
                ->update($class, 'r')->set('r.' . $field, ':uid')->where('r.' . $field . ' = :xref')
                ->setParameter('uid', $uids[(string) $xref])->setParameter('xref', $xref);
            if (null !== $where) {
                $update->andWhere('r.' . $where . ' = :value')->setParameter('value', $value);
            }
            $update->getQuery()->execute();
        }
    }
}
