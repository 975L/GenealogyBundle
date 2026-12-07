<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\EventActs;

// The records proving a union of relatives link by link: the marriage of each union of the common ancestors the two lines come from, the birth of everybody down each line naming their parents, then the marriage of the spouses; each with its date and the address of its scan, none when no record attests it yet
final class ImplexProofs
{
    // The links of a union of relatives, $trans writing a text of the bundle in the reader's language, $act giving the address of the record attesting a date (EventActs::url())
    /**
     * @param array{person: Person, other: Person, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship
     * @param \Closure(string, array<string, int|string>): string                                                              $trans
     * @param \Closure(Person|Family, string): ?string                                                                         $act
     *
     * @return list<array{text: string, date: ?string, url: ?string}>
     */
    public static function of(Family $family, array $kinship, \Closure $trans, \Closure $act): array
    {
        $lines = [array_reverse($kinship['personLine']), array_reverse($kinship['otherLine'])];

        // The unions of the common ancestors heading the lines, once each
        $unions = [];
        foreach ($lines as $line) {
            $union = [] === $line ? null : $line[0]->getParentFamily();
            if (null !== $union) {
                $unions[spl_object_id($union)] = $union;
            }
        }

        $proofs = array_map(static fn (Family $union): array => self::marriage($union, $trans, $act), array_values($unions));
        foreach ($lines as $line) {
            foreach ($line as $person) {
                $proofs[] = self::birth($person, $trans, $act);
            }
        }
        $proofs[] = self::marriage($family, $trans, $act);

        return $proofs;
    }

    // The birth of a person, naming their parents
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param \Closure(Person|Family, string): ?string            $act
     *
     * @return array{text: string, date: ?string, url: ?string}
     */
    private static function birth(Person $person, \Closure $trans, \Closure $act): array
    {
        $text = $trans('chart.implex_birth_' . match ($person->getSex()) {
            Sex::Male => 'm',
            Sex::Female => 'f',
            Sex::Unknown => 'u',
        }, [
            '%name%' => $person->getFullName(),
            '%father%' => $person->getFather()?->getFullName() ?? '?',
            '%mother%' => $person->getMother()?->getFullName() ?? '?',
        ]);

        return ['text' => $text, 'date' => EventActs::lifeDate($person, 'birth', $trans), 'url' => $act($person, 'birth')];
    }

    // The marriage of a union, naming its spouses
    /**
     * @param \Closure(string, array<string, int|string>): string $trans
     * @param \Closure(Person|Family, string): ?string            $act
     *
     * @return array{text: string, date: ?string, url: ?string}
     */
    private static function marriage(Family $family, \Closure $trans, \Closure $act): array
    {
        $text = $trans('chart.implex_marriage', [
            '%husband%' => $family->getHusband()?->getFullName() ?? '?',
            '%wife%' => $family->getWife()?->getFullName() ?? '?',
        ]);

        return ['text' => $text, 'date' => EventActs::date($family, 'marriage', $trans), 'url' => $act($family, 'marriage')];
    }
}
