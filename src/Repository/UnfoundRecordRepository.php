<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Repository;

use c975L\GenealogyBundle\Entity\UnfoundRecord;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<UnfoundRecord> */
class UnfoundRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UnfoundRecord::class);
    }

    // The keys of the records marked as not found, "<uid>:birth", for a lookup
    /** @return array<string, true> */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->createQueryBuilder('u')->select('u.uid', 'u.kind')->getQuery()->getArrayResult() as $row) {
            $keys[$row['uid'] . ':' . $row['kind']] = true;
        }

        return $keys;
    }

    // The mark of one record of a person, by its uid and kind
    public function findOneByRecord(string $uid, string $kind): ?UnfoundRecord
    {
        return $this->findOneBy(['uid' => $uid, 'kind' => $kind]);
    }
}
