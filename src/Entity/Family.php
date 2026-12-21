<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Repository\FamilyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A couple and their children as the GEDCOM groups them, with the events of the union (marriage, divorce)
#[ORM\Entity(repositoryClass: FamilyRepository::class)]
#[ORM\Table(name: 'genealogy_family')]
#[ORM\Index(name: 'genealogy_family_xref', fields: ['xref'])]
class Family
{
    use CitedTrait;
    use TreeRecordTrait;
    use UidTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Person $husband = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Person $wife = null;

    /** @var Collection<int, Person> */
    #[ORM\OneToMany(targetEntity: Person::class, mappedBy: 'parentFamily')]
    #[ORM\OrderBy(['birthYear' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $children;

    /** @var Collection<int, Event> */
    #[ORM\OneToMany(targetEntity: Event::class, mappedBy: 'family', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $events;

    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'genealogy_family_media')]
    private Collection $media;

    // The id is not unique: two families swapping their numbers in one import would break the flush
    public function __construct(
        #[ORM\Column(length: 20, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\Length(max: 20)]
        private string $xref,
    ) {
        $this->uid = self::newUid();
        $this->children = new ArrayCollection();
        $this->events = new ArrayCollection();
        $this->media = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getXref(): string
    {
        return $this->xref;
    }

    public function getHusband(): ?Person
    {
        return $this->husband;
    }

    public function getWife(): ?Person
    {
        return $this->wife;
    }

    public function setSpouses(?Person $husband, ?Person $wife): static
    {
        $this->husband = $husband;
        $this->wife = $wife;

        return $this;
    }

    // The other spouse of this person, null when they are alone in the family or not in it
    public function getSpouseOf(Person $person): ?Person
    {
        return match ($person) {
            $this->husband => $this->wife,
            $this->wife => $this->husband,
            default => null,
        };
    }

    /** @return Collection<int, Person> */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    /** @return Collection<int, Event> */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    /** @param list<Event> $events */
    public function replaceEvents(array $events): static
    {
        $this->events->clear();
        foreach ($events as $event) {
            $this->events->add($event->setFamily($this)->setPosition($this->events->count()));
        }

        return $this;
    }
}
