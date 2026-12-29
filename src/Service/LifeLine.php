<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;

// The life of a person told in the order it was lived: their own events, those of their unions, the births of their children and the deaths of their parents, spouses and children while they lived, each with the sources it is read in
/**
 * @phpstan-type Citation array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool, media?: ?string, otherMedia?: list<string>}
 * @phpstan-type Line array{event: Event, tie: ?string, people: list<Person>, citations: list<Citation>}
 * @phpstan-type Unions list<array{spouse: ?Person, family: Family}>
 */
final class LifeLine
{
    // The events closing a life, told after everything else whatever their date
    private const array CLOSING = ['DEAT', 'BURI', 'CREM', 'PROB'];

    // The lines of a life, then the sources the person or their unions cite without any line giving them
    /**
     * @param Unions $unions
     *
     * @return array{lines: list<Line>, others: list<Citation>}
     */
    public static function of(Person $person, array $unions): array
    {
        $cited = array_merge($person->getCitations(), ...array_map(static fn (array $union): array => $union['family']->getCitations(), $unions));
        $lines = array_map(static fn (Event $event): array => self::line($event, null, [], $event->getCitations()), array_values($person->getEvents()->toArray()));
        foreach ($unions as $union) {
            array_push($lines, ...self::union($union['family'], $union['spouse']));
        }
        foreach (self::relatives($person, $unions) as [$relative, $tie, $kinds]) {
            $event = EventActs::event($relative, $kinds);
            if (null !== $event && self::lived($person, $event)) {
                $lines[] = self::line($event, $tie, [$relative], self::common($event->getCitations(), $cited));
            }
        }
        usort($lines, static fn (array $one, array $other): int => self::rank($one) <=> self::rank($other));
        $given = array_merge([], ...array_column($lines, 'citations'));

        return ['lines' => $lines, 'others' => self::once(array_filter($cited, static fn (array $citation): bool => !self::among($citation, $given)))];
    }

    // The events of a union, the sources of the union itself joining those of its marriage
    /** @return list<Line> */
    private static function union(Family $family, ?Person $spouse): array
    {
        $lines = [];
        $marriage = $family->getEvent('MARR');
        foreach ($family->getEvents() as $event) {
            $lines[] = self::line($event, 'with', null !== $spouse ? [$spouse] : [], [...$event->getCitations(), ...($event === $marriage ? $family->getCitations() : [])]);
        }

        return $lines;
    }

    // The relatives whose events mark the life, with how they are tied to the person and the kinds their date is read in
    /**
     * @param Unions $unions
     *
     * @return \Generator<array{Person, string, list<string>}>
     */
    private static function relatives(Person $person, array $unions): \Generator
    {
        foreach (['father' => $person->getFather(), 'mother' => $person->getMother()] as $tie => $parent) {
            if (null !== $parent) {
                yield [$parent, $tie, EventActs::KINDS['death']];
            }
        }
        foreach ($unions as $union) {
            if (null !== $union['spouse']) {
                yield [$union['spouse'], 'spouse_' . strtolower($union['spouse']->getSex()->value), EventActs::KINDS['death']];
            }
            foreach ($union['family']->getChildren() as $child) {
                $tie = 'child_' . strtolower($child->getSex()->value);
                yield [$child, $tie, EventActs::KINDS['birth']];
                yield [$child, $tie, EventActs::KINDS['death']];
            }
        }
    }

    // Whether an event of a relative happened in the life of the person, the dates compared as far as both are known
    private static function lived(Person $person, Event $event): bool
    {
        $birth = EventActs::event($person, EventActs::KINDS['birth']);
        $death = EventActs::event($person, EventActs::KINDS['death']);

        return self::compare($birth?->getDateSort(), $event->getDateSort()) <= 0 && self::compare($event->getDateSort(), $death?->getDateSort()) <= 0;
    }

    // Two sorting dates compared on the parts both know, equal when either is unknown
    private static function compare(?string $one, ?string $other): int
    {
        $one = str_replace('-00', '', (string) $one);
        $other = str_replace('-00', '', (string) $other);
        $length = min(\strlen($one), \strlen($other));

        return strcmp(substr($one, 0, $length), substr($other, 0, $length));
    }

    // Where a line stands: the birth first, then the dated events, the undated ones, and what closes the life in the order of its kinds, dated or not
    /**
     * @param Line $line
     *
     * @return array{int, int, string}
     */
    private static function rank(array $line): array
    {
        $event = $line['event'];
        $own = null === $line['tie'];
        $closing = array_search($event->getKind(), self::CLOSING, true);
        $stage = match (true) {
            $own && 'BIRT' === $event->getKind() => 0,
            $own && false !== $closing => 3,
            null === $event->getDateSort() => 2,
            default => 1,
        };

        return [$stage, 3 === $stage ? (int) $closing : 0, (string) $event->getDateSort()];
    }

    /**
     * @param list<Person>   $people
     * @param list<Citation> $citations
     *
     * @return Line
     */
    private static function line(Event $event, ?string $tie, array $people, array $citations): array
    {
        return ['event' => $event, 'tie' => [] !== $people ? $tie : null, 'people' => $people, 'citations' => self::once($citations)];
    }

    // The citations a relative's event shares with the person, the others being told on the relative's own sheet
    /**
     * @param list<Citation> $citations
     * @param list<Citation> $cited
     *
     * @return list<Citation>
     */
    private static function common(array $citations, array $cited): array
    {
        return array_values(array_filter($citations, static fn (array $citation): bool => self::among($citation, $cited)));
    }

    // Each citation once
    /**
     * @param array<Citation> $citations
     *
     * @return list<Citation>
     */
    private static function once(array $citations): array
    {
        $kept = [];
        foreach ($citations as $citation) {
            if (!self::among($citation, $kept)) {
                $kept[] = $citation;
            }
        }

        return $kept;
    }

    // Whether a citation says nothing these do not: the same source, page and scan, and its note unless the page of the scan gives it
    /**
     * @param Citation       $citation
     * @param list<Citation> $citations
     */
    private static function among(array $citation, array $citations): bool
    {
        $media = $citation['media'] ?? null;

        return array_any($citations, static fn (array $given): bool => $given['source'] === $citation['source']
            && $given['page'] === $citation['page']
            && \in_array($media, [null, $given['media'] ?? null], true)
            && (null !== $media || \in_array($citation['note'], [null, $given['note']], true)));
    }
}
