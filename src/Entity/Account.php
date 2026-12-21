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

// A member's account tied to the person they are in the tree, set by an administrator once the account is approved: keyed by the account's id and the person's uid, so that neither a new import nor the account's own table is touched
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

    // The column keeps its former name so that UidBackfill turns the ids it held into uids where they are
    #[ORM\Column(name: 'xref', length: 36, options: ['collation' => Person::XREF_COLLATION])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 36)]
    private ?string $uid = null;

    public function __toString(): string
    {
        return (string) $this->uid;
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

    public function getUid(): ?string
    {
        return $this->uid;
    }

    public function setUid(?string $uid): static
    {
        $this->uid = $uid;

        return $this;
    }
}
