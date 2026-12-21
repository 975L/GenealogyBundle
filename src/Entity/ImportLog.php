<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\ImportLogRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// One import of a GEDCOM: when, from which file (its sha256 telling whether anything changed since), how many records it brought and the people it paired with doubt, to check
#[ORM\Entity(repositoryClass: ImportLogRepository::class)]
#[ORM\Table(name: 'genealogy_import_log')]
class ImportLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $importedAt;

    // The people paired with doubt (ImportChecks), each with its answer once given; nullable so that the column joins a filled table
    /** @var list<array{since: int, until: int, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}>|null */
    #[ORM\Column(nullable: true)]
    private ?array $checks = null;

    /** @param array<string, int> $counts */
    public function __construct(
        #[ORM\Column(length: 64)]
        #[Assert\Length(max: 64)]
        private string $checksum,
        #[ORM\Column]
        private array $counts,
    ) {
        $this->importedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getImportedAt(): \DateTimeImmutable
    {
        return $this->importedAt;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    /** @return array<string, int> */
    public function getCounts(): array
    {
        return $this->counts;
    }

    /** @return list<array{since: int, until: int, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}> */
    public function getChecks(): array
    {
        return $this->checks ?? [];
    }

    /** @param list<array{since: int, until: int, kind: string, uid: string, formerUid: string, xref: string, formerXref: string, name: string, formerName: string, answer: ?string}> $checks */
    public function setChecks(array $checks): static
    {
        $this->checks = [] !== $checks ? $checks : null;

        return $this;
    }
}
