<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Repository\EventRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// One event of a life or of a family (a birth, a marriage, an occupation), its GEDCOM tag kept as its kind and its date both as written and as a sortable key
#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ORM\Table(name: 'genealogy_event')]
#[ORM\Index(name: 'genealogy_event_kind_sort', fields: ['kind', 'dateSort'])]
class Event
{
    use CitedTrait;

    // The families of events, each kind in one, those named nowhere being other
    public const array GROUPS = [
        'birth' => ['BIRT', 'CHR', 'BAPM', 'ADOP', 'CONF'],
        'union' => ['ENGA', 'MARB', 'MARC', 'MARL', 'MARS', 'MARR', 'DIVF', 'DIV', 'ANUL'],
        'death' => ['DEAT', 'BURI', 'CREM', 'WILL', 'PROB'],
        'work' => ['OCCU', 'EDUC', 'GRAD', 'RETI'],
        'home' => ['RESI', 'CENS', 'EMIG', 'IMMI', 'NATU', 'NATI'],
        'military' => ['_MILT'],
        'health' => ['_MDCL'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'events')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Person $person = null;

    #[ORM\ManyToOne(inversedBy: 'events')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Family $family = null;

    // The kind of event the genealogy software names in its TYPE: a custom EVEN (« Civil baptism »), a military service
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $type = null;

    // What the GEDCOM says beside its tag and type: the occupation of an OCCU, the words of a custom EVEN
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $value = null;

    // Where it happened beside its place: the street of a residence, as the genealogy software writes it
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $address = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $dateRaw = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $dateSort = null;

    #[ORM\Column(nullable: true)]
    private ?int $year = null;

    #[ORM\Column(nullable: true)]
    private ?int $month = null;

    #[ORM\Column(nullable: true)]
    private ?int $day = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $qualifier = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Place $place = null;

    // The notes the software keeps on the event itself; nullable so that the column joins a filled table on any database
    /** @var list<string>|null */
    #[ORM\Column(nullable: true)]
    private ?array $notes = null;

    // Its rank in the record, the order the genealogy software wrote the events in, an undated one included
    #[ORM\Column]
    private int $position = 0;

    public function __construct(
        #[ORM\Column(length: 10)]
        #[Assert\Length(max: 10)]
        private string $kind,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getPerson(): ?Person
    {
        return $this->person;
    }

    public function setPerson(?Person $person): static
    {
        $this->person = $person;

        return $this;
    }

    public function getFamily(): ?Family
    {
        return $this->family;
    }

    public function setFamily(?Family $family): static
    {
        $this->family = $family;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): static
    {
        $this->type = null !== $type ? mb_substr($type, 0, 100) : null;

        return $this;
    }

    // The family of events the kind belongs to, the colour and sign the pages give it
    public function getGroup(): string
    {
        return self::groupOf($this->kind);
    }

    // The family of events of a kind: birth, union, death, work, home, military, health, anything else being other
    public static function groupOf(string $kind): string
    {
        foreach (self::GROUPS as $group => $kinds) {
            if (\in_array($kind, $kinds, true)) {
                return $group;
            }
        }

        return 'other';
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function setValue(?string $value): static
    {
        $this->value = null !== $value ? mb_substr($value, 0, 255) : null;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = null !== $address ? mb_substr($address, 0, 255) : null;

        return $this;
    }

    // The date as the GEDCOM writes it, its parts read for sorting and anniversaries
    public function setDate(?GedcomDate $date): static
    {
        $this->dateRaw = null !== $date ? mb_substr($date->raw, 0, 100) : null;
        $this->dateSort = $date?->sortKey();
        $this->year = $date?->year;
        $this->month = $date?->month;
        $this->day = $date?->day;
        $this->qualifier = $date?->qualifier;

        return $this;
    }

    public function getDateRaw(): ?string
    {
        return $this->dateRaw;
    }

    public function getDateSort(): ?string
    {
        return $this->dateSort;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function getMonth(): ?int
    {
        return $this->month;
    }

    public function getDay(): ?int
    {
        return $this->day;
    }

    // The date as a person's sheet keeps it, its qualifier, its year with the month and day known, then the year closing a range: "1850-04-03", "about 1850-04", "between 1850 1860"; null without a year
    public function getDateKey(): ?string
    {
        if (null === $this->year) {
            return null;
        }

        $date = \sprintf('%04d', $this->year) . (null !== $this->month ? \sprintf('-%02d', $this->month) . (null !== $this->day ? \sprintf('-%02d', $this->day) : '') : '');

        return trim(($this->qualifier ?? '') . ' ' . $date . ' ' . ($this->getEndYear() ?? ''));
    }

    // The year closing a range, read again from the date as written since only its opening is stored
    public function getEndYear(): ?int
    {
        return GedcomDate::parse($this->dateRaw)?->endYear;
    }

    public function getQualifier(): ?string
    {
        return $this->qualifier;
    }

    public function getPlace(): ?Place
    {
        return $this->place;
    }

    public function setPlace(?Place $place): static
    {
        $this->place = $place;

        return $this;
    }

    /** @return list<string> */
    public function getNotes(): array
    {
        return $this->notes ?? [];
    }

    /** @param list<string> $notes */
    public function setNotes(array $notes): static
    {
        $this->notes = [] !== $notes ? $notes : null;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }
}
