<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// What keeps a person or a family the same from one import to the next: its uid, given once and frozen, whatever id the genealogy software numbers it with this time, and the _UID the file gives it, if any
trait UidTrait
{
    public const string UID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    // Nullable so that the column joins a filled table, UidBackfill giving one to each row before the next import
    #[ORM\Column(length: 36, unique: true, nullable: true)]
    #[Assert\Length(max: 36)]
    private ?string $uid = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Length(max: 64)]
    private ?string $fileUid = null;

    // A new uid, time-ordered (UUID v7)
    public static function newUid(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    // Whether a value is written as a uid rather than as an id of the genealogy software
    public static function isUid(string $value): bool
    {
        return 1 === preg_match('/^' . self::UID_PATTERN . '$/', $value);
    }

    // The id of the genealogy software for a row stored before uids, until UidBackfill runs: its links keep working meanwhile
    public function getUid(): string
    {
        return $this->uid ?? $this->xref;
    }

    // Only for a uid handed back to the record it was taken from (ImportChecks)
    public function setUid(string $uid): static
    {
        $this->uid = $uid;

        return $this;
    }

    public function getFileUid(): ?string
    {
        return $this->fileUid;
    }

    public function setFileUid(?string $fileUid): static
    {
        $this->fileUid = null !== $fileUid && '' !== trim($fileUid) ? mb_substr(trim($fileUid), 0, 64) : null;

        return $this;
    }

    // The id this import numbers the record with, which may differ from the former one
    public function setXref(string $xref): static
    {
        $this->xref = $xref;

        return $this;
    }
}
