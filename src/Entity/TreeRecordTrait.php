<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Entity;

use Doctrine\Common\Collections\Collection;

// What a person and a family read the same way from their events and media, each mapping its own collections
trait TreeRecordTrait
{
    // The first event of this kind, its birth for "BIRT"
    public function getEvent(string $kind): ?Event
    {
        return $this->events->findFirst(static fn (int $key, Event $event): bool => $kind === $event->getKind());
    }

    /** @return Collection<int, Media> */
    public function getMedia(): Collection
    {
        return $this->media;
    }

    // The media replaced as a whole by those of the last import
    /** @param list<Media> $media */
    public function replaceMedia(array $media): static
    {
        $this->media->clear();
        foreach ($media as $item) {
            $this->media->add($item);
        }

        return $this;
    }
}
