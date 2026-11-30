<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\AccountRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A member's account tied to the person they are in the tree, set by an administrator once the account is approved: keyed by the account's id and the person's id in the genealogy software, so that neither a new import nor the account's own table is touched
#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[ORM\Table(name: 'genealogy_account')]
class Account implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(unique: true)]
    #[Assert\NotNull]
    #[Assert\Positive]
    private ?int $userId = null;

    #[ORM\Column(length: 20, options: ['collation' => Person::XREF_COLLATION])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    private ?string $xref = null;

    public function __toString(): string
    {
        return (string) $this->xref;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(?int $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function getXref(): ?string
    {
        return $this->xref;
    }

    public function setXref(?string $xref): static
    {
        $this->xref = $xref;

        return $this;
    }
}
