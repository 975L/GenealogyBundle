<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\MediaRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A file the GEDCOM attaches to people or families (a scan, a photo), its path kept relative to the media folder and its note being the transcription written in the genealogy software
#[ORM\Entity(repositoryClass: MediaRepository::class)]
#[ORM\Table(name: 'genealogy_media')]
class Media implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 500)]
    #[Assert\Length(max: 500)]
    private string $path = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $title = null;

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
        return $this->title ?? basename($this->path);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getXref(): string
    {
        return $this->xref;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    // The extension in lower case, "jpg" or "pdf"
    public function getExtension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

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
