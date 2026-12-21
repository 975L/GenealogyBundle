<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\UnfoundRecordRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A civil record searched for in vain, marked on the site so that the missing sources no longer ask for it: kept by the uid of its person or family and the record's kind, a new import keeping it
#[ORM\Entity(repositoryClass: UnfoundRecordRepository::class)]
#[ORM\Table(name: 'genealogy_unfound_record')]
#[ORM\UniqueConstraint(name: 'genealogy_unfound_record_key', fields: ['uid', 'kind'])]
class UnfoundRecord implements \Stringable
{
    // The records the missing sources ask for, a person's birth and death and a couple's marriage
    public const array KINDS = ['birth', 'death', 'marriage'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(
        // The column keeps its former name so that UidBackfill turns the ids it held into uids where they are
        #[ORM\Column(name: 'xref', length: 36, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\NotBlank]
        #[Assert\Length(max: 36)]
        private string $uid,
        #[ORM\Column(length: 10)]
        #[Assert\Choice(choices: self::KINDS)]
        #[Assert\Length(max: 10)]
        private string $kind,
        // The record as it was named when marked, kept once its person is gone from the tree
        #[ORM\Column(length: 255)]
        #[Assert\Length(max: 255)]
        private string $label,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->label;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    // The key the missing sources name the record by, "I0001:birth"
    public function getKey(): string
    {
        return $this->uid . ':' . $this->kind;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $note = trim((string) $note);
        $this->note = '' !== $note ? $note : null;

        return $this;
    }
}
