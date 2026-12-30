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

// Sources cited by a record or event with page, note, certainty and scan ids, rewritten whole at each import
trait CitedTrait
{
    // Nullable so that the column joins a table already filled, on any database: none is read as an empty list
    /** @var list<array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool, media?: ?string, otherMedia?: list<string>}>|null */
    #[ORM\Column(nullable: true)]
    private ?array $citations = null;

    /** @return list<array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool, media?: ?string, otherMedia?: list<string>}> */
    public function getCitations(): array
    {
        return $this->citations ?? [];
    }

    /** @param list<array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool, media?: ?string, otherMedia?: list<string>}> $citations */
    public function setCitations(array $citations): static
    {
        $this->citations = [] !== $citations ? $citations : null;

        return $this;
    }
}
