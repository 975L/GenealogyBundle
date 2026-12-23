<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A person of the tree as the last GEDCOM imported describes them, kept under their uid so that whatever points to them (a fact, an account) survives the next import, the id of the genealogy software ("I0001") changing when it renumbers
#[ORM\Entity(repositoryClass: PersonRepository::class)]
#[ORM\Table(name: 'genealogy_person')]
#[ORM\Index(name: 'genealogy_person_surname', fields: ['surname'])]
#[ORM\Index(name: 'genealogy_person_xref', fields: ['xref'])]
class Person implements \Stringable
{
    use CitedTrait;
    use TreeRecordTrait;
    use UidTrait;

    // What a route accepts as an id, any the import keeps but a slash or an at sign
    public const string XREF_REQUIREMENT = '[^/@]{1,20}';

    // The id of an address: a uid, or an id of the file an older link still gives, redirected to its uid
    public const string ID_REQUIREMENT = self::UID_PATTERN . '|' . self::XREF_REQUIREMENT;

    // The ids of the genealogy software tell case apart ("I1" and "i1" are two people), so do their columns
    public const string XREF_COLLATION = 'utf8mb4_bin';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The first id the genealogy software gave the person, written on their papers, kept once an import numbers them otherwise; null while it is still theirs
    #[ORM\Column(length: 20, nullable: true, options: ['collation' => self::XREF_COLLATION])]
    #[Assert\Length(max: 20)]
    private ?string $reference = null;

    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255)]
    private string $givenNames = '';

    #[ORM\Column(length: 120)]
    #[Assert\Length(max: 120)]
    private string $surname = '';

    // The names beside the one above, each with its kind (RecordMapper::NAME_TYPES or the software's own words, null when unknown); nullable so that the column joins a filled table on any database
    /** @var list<array{type: ?string, givenNames: string, surname: string}>|null */
    #[ORM\Column(nullable: true)]
    private ?array $otherNames = null;

    #[ORM\Column(enumType: Sex::class)]
    private Sex $sex = Sex::Unknown;

    #[ORM\Column(nullable: true)]
    private ?int $birthYear = null;

    #[ORM\Column(nullable: true)]
    private ?int $deathYear = null;

    // The birth and death dates as their events give them (Event::getDateKey()), qualifier, month, day and closing year included
    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $birthDate = null;

    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $deathDate = null;

    // Whether the GEDCOM records a death, dated or not
    #[ORM\Column]
    private bool $deceased = false;

    // The family this person is a child of, the first one the GEDCOM names
    #[ORM\ManyToOne(inversedBy: 'children')]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Family $parentFamily = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $notes = [];

    // The addresses the genealogy software gives the person (their websites), http(s) only; nullable so that the column joins a filled table on any database
    /** @var list<string>|null */
    #[ORM\Column(nullable: true)]
    private ?array $links = null;

    // The people tied to this one beside the family, by their id in the genealogy software, with the tie as written (godfather, witness...)
    /** @var list<array{xref: string, relation: ?string}>|null */
    #[ORM\Column(nullable: true)]
    private ?array $associations = null;

    /** @var Collection<int, Event> */
    #[ORM\OneToMany(targetEntity: Event::class, mappedBy: 'person', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $events;

    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'genealogy_person_media')]
    private Collection $media;

    // The id is not unique: two people swapping their numbers in one import would break the flush
    public function __construct(
        #[ORM\Column(length: 20, options: ['collation' => self::XREF_COLLATION])]
        #[Assert\Length(max: 20)]
        private string $xref,
    ) {
        $this->uid = self::newUid();
        $this->events = new ArrayCollection();
        $this->media = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getFullName();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getXref(): string
    {
        return $this->xref;
    }

    // The id this import numbers the person with, the first one they had being kept for their papers
    public function setXref(string $xref): static
    {
        $this->reference ??= $xref !== $this->xref ? $this->xref : null;
        $this->xref = $xref;

        return $this;
    }

    // The id written for a reader, on the pages, the documents and their names: the first one given, whatever the software numbers the person with since
    public function getReference(): string
    {
        return $this->reference ?? $this->xref;
    }

    // Only for an id handed back to the person it was taken from, or taken from someone else (ImportChecks)
    public function setReference(?string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getGivenNames(): string
    {
        return $this->givenNames;
    }

    // The first given name, the one the family uses
    public function getFirstName(): string
    {
        return explode(' ', trim($this->givenNames))[0];
    }

    public function getSurname(): string
    {
        return $this->surname;
    }

    public function setName(string $givenNames, string $surname): static
    {
        $this->givenNames = mb_substr(trim($givenNames), 0, 255);
        $this->surname = mb_substr(trim($surname), 0, 120);

        return $this;
    }

    // Given names then surname in capitals, "Louis MARTIN", as every page and document writes a person; "?" when the GEDCOM names neither
    public function getFullName(): string
    {
        return self::writtenName($this->givenNames, $this->surname);
    }

    // The full name written from given names and surname, for a list read without its people
    public static function writtenName(string $givenNames, string $surname): string
    {
        $name = trim($givenNames . ' ' . mb_strtoupper($surname));

        return '' !== $name ? $name : '?';
    }

    /** @return list<array{type: ?string, givenNames: string, surname: string}> */
    public function getOtherNames(): array
    {
        return $this->otherNames ?? [];
    }

    /** @param list<array{type: ?string, givenNames: string, surname: string}> $otherNames */
    public function setOtherNames(array $otherNames): static
    {
        $this->otherNames = [] !== $otherNames ? $otherNames : null;

        return $this;
    }

    public function getSex(): Sex
    {
        return $this->sex;
    }

    public function setSex(Sex $sex): static
    {
        $this->sex = $sex;

        return $this;
    }

    public function getBirthYear(): ?int
    {
        return $this->birthYear;
    }

    public function getDeathYear(): ?int
    {
        return $this->deathYear;
    }

    public function isDeceased(): bool
    {
        return $this->deceased;
    }

    public function setLifeSpan(?int $birthYear, ?int $deathYear, bool $deceased): static
    {
        $this->birthYear = $birthYear;
        $this->deathYear = $deathYear;
        $this->deceased = $deceased || null !== $deathYear;

        return $this;
    }

    public function getBirthDate(): ?string
    {
        return $this->birthDate;
    }

    public function getDeathDate(): ?string
    {
        return $this->deathDate;
    }

    public function setLifeDates(?string $birthDate, ?string $deathDate): static
    {
        $this->birthDate = $birthDate;
        $this->deathDate = $deathDate;

        return $this;
    }

    public function getParentFamily(): ?Family
    {
        return $this->parentFamily;
    }

    public function setParentFamily(?Family $parentFamily): static
    {
        $this->parentFamily = $parentFamily;

        return $this;
    }

    public function getFather(): ?self
    {
        return $this->parentFamily?->getHusband();
    }

    public function getMother(): ?self
    {
        return $this->parentFamily?->getWife();
    }

    /** @return list<string> */
    public function getNotes(): array
    {
        return $this->notes;
    }

    /** @param list<string> $notes */
    public function setNotes(array $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    /** @return list<string> */
    public function getLinks(): array
    {
        return $this->links ?? [];
    }

    /** @param list<string> $links */
    public function setLinks(array $links): static
    {
        $this->links = [] !== $links ? $links : null;

        return $this;
    }

    /** @return list<array{xref: string, relation: ?string}> */
    public function getAssociations(): array
    {
        return $this->associations ?? [];
    }

    /** @param list<array{xref: string, relation: ?string}> $associations */
    public function setAssociations(array $associations): static
    {
        $this->associations = [] !== $associations ? $associations : null;

        return $this;
    }

    /** @return Collection<int, Event> */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    // The events replaced as a whole, those of the previous import removed with their rows
    /** @param list<Event> $events */
    public function replaceEvents(array $events): static
    {
        $this->events->clear();
        foreach ($events as $event) {
            $this->events->add($event->setPerson($this)->setPosition($this->events->count()));
        }

        return $this;
    }
}
