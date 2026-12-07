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

    // The keys of the records marked as not found, "I0001:birth", for a lookup
    /** @return array<string, true> */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->createQueryBuilder('u')->select('u.xref', 'u.kind')->getQuery()->getArrayResult() as $row) {
            $keys[$row['xref'] . ':' . $row['kind']] = true;
        }

        return $keys;
    }

    public function findOneByRecord(string $xref, string $kind): ?UnfoundRecord
    {
        return $this->findOneBy(['xref' => $xref, 'kind' => $kind]);
    }
}
