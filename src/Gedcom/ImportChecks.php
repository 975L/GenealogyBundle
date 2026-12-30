<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use Doctrine\ORM\EntityManagerInterface;

// Doubtful pairs answered by a human, the tree then restored as if paired right, uids returned and history retold
class ImportChecks
{
    public const string SAME = 'same';

    public const string DIFFERENT = 'different';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TreeCacheInvalidator $treeCacheInvalidator,
        private readonly UidBackfill $uidBackfill,
    ) {
    }

    // The pairs still waiting for an answer, the latest import first, a person gone since being left out
    /** @return list<array{log: int, index: int, importedAt: \DateTimeImmutable, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string}> */
    public function open(): array
    {
        $logs = $this->entityManager->getRepository(ImportLog::class)->findBy([], ['id' => \SortDirection::Descending]);
        $held = $this->heldUids($logs);
        $open = [];
        foreach ($logs as $log) {
            foreach ($log->getChecks() as $index => $check) {
                if (null === $check['answer'] && isset($held[$check['uid']])) {
                    $open[] = ['log' => (int) $log->getId(), 'index' => $index, 'importedAt' => $log->getImportedAt()] + array_diff_key($check, ['since' => 0, 'until' => 0, 'answer' => 0]);
                }
            }
        }

        return $open;
    }

    // Answers a pair: the same person given back the uid of the one removed, or two people, the one kept taking a uid of their own; returns the uid the person holds then
    /** @throws \InvalidArgumentException when the pair is unknown, answered already, gone since or its former uid is taken */
    public function resolve(int $logId, int $index, string $answer): string
    {
        $log = $this->entityManager->find(ImportLog::class, $logId) ?? throw new \InvalidArgumentException(sprintf('No import #%d.', $logId));
        $checks = $log->getChecks();
        $check = $checks[$index] ?? throw new \InvalidArgumentException(sprintf('No pair #%d in import #%d.', $index, $logId));
        if (!\in_array($answer, [self::SAME, self::DIFFERENT], true)) {
            throw new \InvalidArgumentException(sprintf('The answer is "%s" or "%s".', self::SAME, self::DIFFERENT));
        }
        if (null !== $check['answer']) {
            throw new \InvalidArgumentException('This pair is answered already.');
        }
        $person = $this->person($check['uid']) ?? throw new \InvalidArgumentException('This person is no longer in the tree.');

        if (RecordMatcher::REPLACED === $check['kind'] && self::SAME === $answer) {
            $this->join($person, $check);
            $checks = self::closeSiblings($checks, $index);
        } elseif (RecordMatcher::KEPT === $check['kind'] && self::DIFFERENT === $answer) {
            $this->split($person, $check, $log->getImportedAt());
        }
        $checks[$index]['answer'] = $answer;
        $log->setChecks($checks);
        $this->entityManager->flush();
        $this->treeCacheInvalidator->invalidate();

        return $person->getUid();
    }

    // The person created given back the uid of the one removed: what holds that uid finds them again, the history of the import no longer telling one gone and one come
    /** @param array{since: int, until: int, uid: string, formerUid: string, formerXref: string} $check */
    private function join(Person $person, array $check): void
    {
        $former = $check['formerUid'];
        if (null !== $this->person($former) || null !== $this->entityManager->getRepository(Family::class)->findOneBy(['uid' => $former])) {
            throw new \InvalidArgumentException('The former uid is held by someone else.');
        }

        $this->dropHistory($person->getUid(), $check);
        $this->dropHistory($former, $check, ' AND h.kind = :kind AND h.action = :action', ['kind' => HistoryEntry::RECORD, 'action' => HistoryAction::Removed]);

        // A record searched for in vain under both uids kept once
        $kinds = array_column($this->entityManager->createQuery('SELECT u.kind FROM ' . UnfoundRecord::class . ' u WHERE u.uid = :former')->setParameter('former', $former)->getScalarResult(), 'kind');
        $this->entityManager->createQuery('DELETE FROM ' . UnfoundRecord::class . ' u WHERE u.uid = :uid AND u.kind IN (:kinds)')->setParameters(['uid' => $person->getUid(), 'kinds' => $kinds ?: ['']])->execute();
        $this->uidBackfill->move([$person->getUid() => $former]);
        $person->setUid($former)->setReference($check['formerXref']);
    }

    // The person kept given a uid of their own: the one they held stays with what was tied to it, told gone on the day of the import, and they are told come
    /** @param array{since: int, until: int, uid: string, name: string, formerName: string} $check */
    private function split(Person $person, array $check, \DateTimeImmutable $importedAt): void
    {
        $uid = Person::newUid();
        $this->dropHistory($check['uid'], $check);
        $this->entityManager->createQuery('UPDATE ' . HistoryEntry::class . ' h SET h.uid = :new WHERE h.uid = :uid AND h.id > :until')->setParameters(['new' => $uid, 'uid' => $check['uid'], 'until' => $check['until']])->execute();

        $day = $importedAt->setTime(0, 0);
        $this->entityManager->persist(new HistoryEntry($check['uid'], HistoryEntry::RECORD, 'INDI', HistoryAction::Removed, [$check['formerName']], null, $day));
        $this->entityManager->persist(new HistoryEntry($uid, HistoryEntry::RECORD, 'INDI', HistoryAction::Added, null, [$check['name']], $day));
        $person->setUid($uid)->setReference(null);
    }

    // The other open pairs of the import naming either person answered as two people, the one just paired settling them
    /**
     * @param list<array{since: int, until: int, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}> $checks
     *
     * @return list<array{since: int, until: int, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}>
     */
    private static function closeSiblings(array $checks, int $index): array
    {
        foreach ($checks as $other => $check) {
            if ($other !== $index && null === $check['answer'] && RecordMatcher::REPLACED === $check['kind'] && ($check['uid'] === $checks[$index]['uid'] || $check['formerUid'] === $checks[$index]['formerUid'])) {
                $checks[$other]['answer'] = self::DIFFERENT;
            }
        }

        return $checks;
    }

    // The history one uid was given by the import, narrowed by a condition when one is given
    /**
     * @param array{since: int, until: int} $check
     * @param array<string, mixed>          $parameters
     */
    private function dropHistory(string $uid, array $check, string $condition = '', array $parameters = []): void
    {
        $this->entityManager->createQuery('DELETE FROM ' . HistoryEntry::class . ' h WHERE h.uid = :uid AND h.id > :since AND h.id <= :until' . $condition)
            ->setParameters(['uid' => $uid, 'since' => $check['since'], 'until' => $check['until']] + $parameters)->execute();
    }

    // The uids of the pairs without an answer still held by a person, as keys, read in one query
    /**
     * @param list<ImportLog> $logs
     *
     * @return array<string, int>
     */
    private function heldUids(array $logs): array
    {
        $uids = [];
        foreach ($logs as $log) {
            foreach ($log->getChecks() as $check) {
                if (null === $check['answer']) {
                    $uids[$check['uid']] = $check['uid'];
                }
            }
        }
        if ([] === $uids) {
            return [];
        }

        $held = $this->entityManager->createQuery('SELECT p.uid FROM ' . Person::class . ' p WHERE p.uid IN (:uids)')->setParameter('uids', array_values($uids))->getSingleColumnResult();

        return array_flip($held);
    }

    // The person holding the uid, null when nobody does
    private function person(string $uid): ?Person
    {
        return $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $uid]);
    }
}
