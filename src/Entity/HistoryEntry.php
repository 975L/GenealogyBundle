<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Repository\HistoryEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// One thing an import added to a person or a family, changed or removed, and the day it was: kept by the uid of its record, its values as they were written, so that it outlives what it tells of
#[ORM\Entity(repositoryClass: HistoryEntryRepository::class)]
#[ORM\Table(name: 'genealogy_history')]
#[ORM\Index(name: 'genealogy_history_xref', fields: ['uid'])]
#[ORM\Index(name: 'genealogy_history_kind', fields: ['kind', 'exact'])]
class HistoryEntry
{
    // The arrival or departure of the person or family itself, the other kinds being what they hold
    public const string RECORD = 'record';

    public const string EVENT = 'event';

    public const string EVENT_NOTE = 'event_note';

    public const string OTHER_NAME = 'other_name';

    public const string MEDIA = 'media';

    public const string SOURCE = 'source';

    public const string TRANSCRIPTION = 'transcription';

    // Every kind a detail has, an event and its notes told by its own GEDCOM tag
    public const array KINDS = [self::RECORD, 'name', self::OTHER_NAME, 'parents', 'spouses', self::EVENT, self::EVENT_NOTE, self::MEDIA, self::SOURCE, 'note', self::TRANSCRIPTION];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param list<string>|null $oldValue
     * @param list<string>|null $newValue
     */
    public function __construct(
        // The uid of the person or family, the id of a media in the genealogy software; the column keeps its former name so that UidBackfill turns the ids it held into uids where they are
        #[ORM\Column(name: 'xref', length: 36, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\Length(max: 36)]
        private string $uid,
        #[ORM\Column(length: 15)]
        #[Assert\Choice(choices: self::KINDS)]
        #[Assert\Length(max: 15)]
        private string $kind,
        // What the kind leaves to tell: the GEDCOM tag of an event or of the event a note is on, the id of a media or a source
        #[ORM\Column(length: 20, nullable: true, options: ['collation' => Person::XREF_COLLATION])]
        #[Assert\Length(max: 20)]
        private ?string $detail,
        #[ORM\Column(length: 10, enumType: HistoryAction::class)]
        private HistoryAction $action,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $oldValue,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $newValue,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $day,
        // Whether it happened that very day, or at some unknown time before its end
        #[ORM\Column]
        private bool $exact = true,
    ) {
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

    public function getDetail(): ?string
    {
        return $this->detail;
    }

    public function getAction(): HistoryAction
    {
        return $this->action;
    }

    /** @return list<string>|null */
    public function getOldValue(): ?array
    {
        return $this->oldValue;
    }

    /** @return list<string>|null */
    public function getNewValue(): ?array
    {
        return $this->newValue;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function isExact(): bool
    {
        return $this->exact;
    }

    // The day it truly happened, once a later file tells it
    public function setExactDay(\DateTimeImmutable $day): static
    {
        $this->day = $day;
        $this->exact = true;

        return $this;
    }
}
