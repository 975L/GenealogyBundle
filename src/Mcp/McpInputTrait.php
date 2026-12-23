<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Mcp;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Mcp\Server\Exception\ToolCallException;

// What the tools share: a person found by their id, a day and a text read the same way, and an entity checked as its screen's form checks it before being written
trait McpInputTrait
{
    // Checked by the constraints of the entity as the screen's form runs them, then written, a refused change taken back off an entity already stored
    private function save(object $entity, bool $managed): void
    {
        try {
            $this->guard->valid($entity);
        } catch (ToolCallException $exception) {
            if ($managed) {
                $this->entityManager->refresh($entity);
            }

            throw $exception;
        }
        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }

    // The person of a uid, or of an id in the genealogy software, refused when nobody has it
    private function person(string $id): Person
    {
        return PersonRepository::named($this->entityManager->getRepository(Person::class), $id) ?? throw new ToolCallException(sprintf('Nobody has the id "%s": find it with genealogy_person_search.', $id));
    }

    // A "Y-m-d" day, null for an empty one, refused when it is no real day
    private static function date(?string $date): ?\DateTimeImmutable
    {
        $date = trim((string) $date);
        if ('' === $date) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false === $day || $day->format('Y-m-d') !== $date) {
            throw new ToolCallException(sprintf('The date "%s" is no day written as "2026-01-31".', $date));
        }

        return $day;
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return '' === $text ? null : $text;
    }
}
