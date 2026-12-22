<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Gedcom\ImportChecks;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// Two people of the tree who may be one, found after an import (Duplicates) and answered by a human: one person, to merge in the genealogy software, or two, never asked again. Kept by their uids, the smaller first, so that the answer outlives the next imports
#[ORM\Entity]
#[ORM\Table(name: 'genealogy_duplicate')]
#[ORM\UniqueConstraint(name: 'genealogy_duplicate_pair', fields: ['uid', 'otherUid'])]
class Duplicate
{
    // The answers a pair takes, those of the import checks
    public const string SAME = ImportChecks::SAME;

    public const string DIFFERENT = ImportChecks::DIFFERENT;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $foundAt;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: [self::SAME, self::DIFFERENT])]
    #[Assert\Length(max: 10)]
    private ?string $answer = null;

    public function __construct(
        #[ORM\Column(length: 36, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\NotBlank]
        #[Assert\Length(max: 36)]
        private string $uid,
        #[ORM\Column(length: 36, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\NotBlank]
        #[Assert\Length(max: 36)]
        private string $otherUid,
    ) {
        $this->foundAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid;
    }

    public function getOtherUid(): string
    {
        return $this->otherUid;
    }

    public function getFoundAt(): \DateTimeImmutable
    {
        return $this->foundAt;
    }

    // Null while nobody has answered
    public function getAnswer(): ?string
    {
        return $this->answer;
    }

    public function setAnswer(?string $answer): static
    {
        $this->answer = $answer;

        return $this;
    }
}
