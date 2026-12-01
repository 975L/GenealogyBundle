<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\SourceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A source the tree cites (a register, a book, a page of a website), kept under its id in the genealogy software; its title is often the address it is read at
#[ORM\Entity(repositoryClass: SourceRepository::class)]
#[ORM\Table(name: 'genealogy_source')]
class Source implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $publication = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(
        #[ORM\Column(length: 20, unique: true, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\Length(max: 20)]
        private string $xref,
    ) {
    }

    public function __toString(): string
    {
        return '' !== $this->title ? $this->title : $this->xref;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getXref(): string
    {
        return $this->xref;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    // The title as an address a member may follow, null when it is no http(s) address
    public function getUrl(): ?string
    {
        return 1 === preg_match('#^https?://\S+$#i', $this->title) ? $this->title : null;
    }

    public function getPublication(): ?string
    {
        return $this->publication;
    }

    public function setPublication(?string $publication): static
    {
        $this->publication = $publication;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }
}
