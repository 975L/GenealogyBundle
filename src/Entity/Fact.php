<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\FactRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A notable fact or story about a person of the tree, written on the site or found by an import (FactDetector), never in the genealogy software: kept by the person's uid, so that a new import keeps it even when the software numbers them anew and the sheet it belongs to is found again. Its content is private, only its date ever meant for a public page
#[ORM\Entity(repositoryClass: FactRepository::class)]
#[ORM\Table(name: 'genealogy_fact')]
#[ORM\Index(name: 'genealogy_fact_xref', fields: ['uid'])]
#[ORM\Index(name: 'genealogy_fact_rule', fields: ['rule', 'uid'])]
class Fact implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $date = null;

    // The person as named in the fact, kept even when they are not, or no longer, in the tree
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private ?string $person = null;

    // The column keeps its former name so that UidBackfill turns the ids it held into uids where they are
    #[ORM\Column(name: 'xref', length: 36, nullable: true, options: ['collation' => Person::XREF_COLLATION])]
    #[Assert\Length(max: 36)]
    private ?string $uid = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $relationship = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private ?string $content = null;

    // The rule of FactDetector that found it, null for a fact written on the site: the import adds it once, never writes it again, and removes it when the tree no longer bears it out
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $rule = null;

    // Kept out of the pages and of the sheet, so that a fact found by an import and not worth telling is not found again by the next
    #[ORM\Column(options: ['default' => false])]
    private bool $hidden = false;

    public function __toString(): string
    {
        return (string) $this->person;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getPerson(): ?string
    {
        return $this->person;
    }

    public function setPerson(?string $person): static
    {
        $this->person = $person;

        return $this;
    }

    public function getUid(): ?string
    {
        return $this->uid;
    }

    public function setUid(?string $uid): static
    {
        $this->uid = $uid;

        return $this;
    }

    public function getRelationship(): ?string
    {
        return $this->relationship;
    }

    public function setRelationship(?string $relationship): static
    {
        $this->relationship = $relationship;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getRule(): ?string
    {
        return $this->rule;
    }

    public function setRule(?string $rule): static
    {
        $this->rule = $rule;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }
}
