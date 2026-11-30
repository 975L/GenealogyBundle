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

// One import of a GEDCOM: when, from which file (its sha256 telling whether anything changed since) and how many records it brought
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
}
