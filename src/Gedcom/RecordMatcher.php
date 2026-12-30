<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;

use function Symfony\Component\String\u;

// Matches stored people and families to the new file in passes, keys pairing only if unique, doubts left to a human
class RecordMatcher
{
    // A pair kept on its id alone, its fingerprint having changed
    public const string KEPT = 'kept';

    // A person removed beside one created, whose fingerprints are alike
    public const string REPLACED = 'replaced';

    // The parts of a fingerprint (names, birth, parents) two people share, two by two, to be told as possibly one
    private const array NEAR = [[0, 1], [0, 2], [1, 2]];

    // Far beyond what a human checks after an import, a bound for a file sharing one fingerprint among thousands
    public const int MAX_CHECKS = 1000;

    // The people of the file paired with those stored, the stored ones left over being removed and the pairs to check told as [kind, stored person, id in the file]
    /**
     * @param list<Person>                             $stored
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return array{matched: array<string, Person>, removed: list<Person>, checks: list<array{string, Person, string}>}
     */
    public function people(array $stored, array $records): array
    {
        $ours = [];
        foreach ($stored as $person) {
            $ours[spl_object_id($person)] = [$person, self::storedPrint($person)];
        }
        $theirs = [];
        foreach ($records['INDI'] ?? [] as $xref => $node) {
            $theirs[(string) $xref] = [$node, self::filePrint($node, $records)];
        }

        $matched = self::claim($ours, $theirs, static fn (array $our): ?string => $our[0]->getFileUid(), static fn (array $their): ?string => $their[0]->valueOf('_UID'));
        $matched += self::claim($ours, $theirs, static fn (array $our): string => $our[0]->getXref() . "\x1F" . self::key($our[1]), static fn (array $their, string $xref): string => $xref . "\x1F" . self::key($their[1]));
        $matched += self::claim($ours, $theirs, static fn (array $our): ?string => self::namedKey($our[1]), static fn (array $their): ?string => self::namedKey($their[1]));
        foreach ([1, 2] as $part) {
            $matched += self::claim($ours, $theirs, static fn (array $our): ?string => self::partKey($our[1], $part), static fn (array $their): ?string => self::partKey($their[1], $part));
        }
        $kept = self::claim($ours, $theirs, static fn (array $our): string => $our[0]->getXref(), static fn (array $their, string $xref): string => $xref);

        $checks = array_map(static fn (Person $person, string $xref): array => [self::KEPT, $person, $xref], $kept, array_keys($kept));

        return [
            'matched' => $matched + $kept,
            'removed' => array_values(array_map(static fn (array $our): Person => $our[0], $ours)),
            'checks' => [...$checks, ...self::near($ours, $theirs)],
        ];
    }

    // The families of the file paired with those stored, once their people are: by _UID, by their spouses' uids, by their spouses' and children's uids, by id at last
    /**
     * @param list<Family>                             $stored
     * @param array<string, array<string, GedcomNode>> $records
     * @param array<string, Person>                    $people  the people of this import by their id in the file
     *
     * @return array{matched: array<string, Family>, removed: list<Family>}
     */
    public function families(array $stored, array $records, array $people): array
    {
        $ours = [];
        foreach ($stored as $family) {
            $ours[spl_object_id($family)] = [$family, [self::uidOf($family->getHusband()), self::uidOf($family->getWife())], array_map(static fn (Person $child): string => $child->getUid(), $family->getChildren()->toArray())];
        }
        $theirs = [];
        foreach ($records['FAM'] ?? [] as $xref => $node) {
            $uids = static fn (string $tag): array => array_values(array_filter(array_map(static fn (GedcomNode $pointer): ?string => self::uidOf($people[$pointer->pointer() ?? ''] ?? null), $node->all($tag))));
            $theirs[(string) $xref] = [$node, [$uids('HUSB')[0] ?? null, $uids('WIFE')[0] ?? null], $uids('CHIL')];
        }

        $couple = static fn (array $side): ?string => [null, null] !== $side[1] ? implode("\x1F", array_map(strval(...), $side[1])) : null;
        $whole = static function (array $side) use ($couple): ?string {
            $children = $side[2];
            sort($children);

            return null !== $couple($side) || [] !== $children ? $couple($side) . "\x1E" . implode("\x1F", $children) : null;
        };

        $matched = self::claim($ours, $theirs, static fn (array $our): ?string => $our[0]->getFileUid(), static fn (array $their): ?string => $their[0]->valueOf('_UID'));
        $matched += self::claim($ours, $theirs, $couple, $couple);
        $matched += self::claim($ours, $theirs, $whole, $whole);
        $matched += self::claim($ours, $theirs, static fn (array $our): string => $our[0]->getXref(), static fn (array $their, string $xref): string => $xref);

        return ['matched' => $matched, 'removed' => array_values(array_map(static fn (array $our): Family => $our[0], $ours))];
    }

    // The fingerprint of a person as stored: names, birth and parents' names, each written without case nor accents
    /** @return array{string, string, string} */
    public static function storedPrint(Person $person): array
    {
        $parents = $person->getParentFamily();

        return [
            self::normalized($person->getGivenNames() . ' ' . $person->getSurname()),
            (string) $person->getBirthDate(),
            self::normalized(self::nameOf($parents?->getHusband()) . ' + ' . self::nameOf($parents?->getWife())),
        ];
    }

    // The fingerprint of a person of the file, read the way the import would store them
    /**
     * @param array<string, array<string, GedcomNode>> $records
     *
     * @return array{string, string, string}
     */
    public static function filePrint(GedcomNode $node, array $records): array
    {
        $parents = null;
        foreach ($node->all('FAMC') as $pointer) {
            $parents ??= $records['FAM'][$pointer->pointer() ?? ''] ?? null;
        }
        $parent = static fn (string $tag): string => self::fileName($records['INDI'][$parents?->first($tag)?->pointer() ?? ''] ?? null);

        return [
            self::normalized(self::fileName($node)),
            (string) RecordMapper::birthDate($node),
            self::normalized($parent('HUSB') . ' + ' . $parent('WIFE')),
        ];
    }

    // Pairs the records left on both sides holding the same key, each key being met once on either side; the records paired are taken out of what is left
    /**
     * @template T of Person|Family
     *
     * @param array<int, array{T, mixed, ...}>             $ours
     * @param array<string, array{GedcomNode, mixed, ...}> $theirs
     *
     * @return array<string, T>
     */
    private static function claim(array &$ours, array &$theirs, callable $ourKey, callable $theirKey): array
    {
        $byOurKey = self::unique(array_map($ourKey, $ours));
        $byTheirKey = self::unique(array_map($theirKey, $theirs, array_map(strval(...), array_keys($theirs))), array_keys($theirs));

        $matched = [];
        foreach (array_intersect_key($byOurKey, $byTheirKey) as $key => $id) {
            $xref = $byTheirKey[$key];
            $matched[$xref] = $ours[$id][0];
            unset($ours[$id], $theirs[$xref]);
        }

        return $matched;
    }

    // The keys met once, to the id holding them; null keys left out
    /**
     * @param array<int|string, ?string> $keys
     * @param list<string>|null          $ids  the ids of $keys when array_map() renumbered them
     *
     * @return array<string, int|string>
     */
    private static function unique(array $keys, ?array $ids = null): array
    {
        if (null !== $ids) {
            $keys = array_combine($ids, $keys);
        }
        $keys = array_filter($keys, static fn (?string $key): bool => null !== $key && '' !== $key);
        $counts = array_count_values($keys);

        $unique = [];
        foreach ($keys as $id => $key) {
            if (1 === $counts[$key]) {
                $unique[$key] = $id;
            }
        }

        return $unique;
    }

    // The people removed whose fingerprint is alike one created: possibly one person whose names, birth or parents were corrected
    /**
     * @param array<int, array{Person, array{string, string, string}}>        $ours
     * @param array<string, array{GedcomNode, array{string, string, string}}> $theirs
     *
     * @return list<array{string, Person, string}>
     */
    private static function near(array $ours, array $theirs): array
    {
        $xrefs = [];
        foreach ($theirs as $xref => [, $print]) {
            foreach (self::nearKeys($print) as $key) {
                $xrefs[$key][$xref] = true;
            }
        }

        $checks = [];
        foreach ($ours as [$person, $print]) {
            $alike = array_replace([], ...array_map(static fn (string $key): array => $xrefs[$key] ?? [], self::nearKeys($print)));
            foreach (array_keys($alike) as $xref) {
                $checks[] = [self::REPLACED, $person, (string) $xref];
                if (\count($checks) >= self::MAX_CHECKS) {
                    return $checks;
                }
            }
        }

        return $checks;
    }

    // The keys two people alike share at least one of: the parts known of a fingerprint, two by two
    /**
     * @param array{string, string, string} $print
     *
     * @return list<string>
     */
    private static function nearKeys(array $print): array
    {
        $known = array_filter($print, static fn (string $part): bool => !\in_array($part, ['', '+'], true));
        $pairs = array_filter(self::NEAR, static fn (array $pair): bool => isset($known[$pair[0]], $known[$pair[1]]));

        return array_values(array_map(static fn (array $pair): string => implode("\x1F", [...$pair, $print[$pair[0]], $print[$pair[1]]]), $pairs));
    }

    // The key a fingerprint is paired by
    /** @param array{string, string, string} $print */
    private static function key(array $print): string
    {
        return implode("\x1F", $print);
    }

    // The key a fingerprint is paired by alone, none for a person without a name
    /** @param array{string, string, string} $print */
    private static function namedKey(array $print): ?string
    {
        return '' !== $print[0] ? self::key($print) : null;
    }

    // Key of names plus birth or parents, so a person is found again when the other changed, none if unknown
    /** @param array{string, string, string} $print */
    private static function partKey(array $print, int $part): ?string
    {
        return '' !== $print[0] && !\in_array($print[$part], ['', '+'], true) ? $part . "\x1F" . $print[0] . "\x1F" . $print[$part] : null;
    }

    // The name of a person of the file as Person::setName() keeps it
    private static function fileName(?GedcomNode $node): string
    {
        [$givenNames, $surname] = RecordMapper::name($node?->first('NAME'));

        return mb_substr(trim($givenNames), 0, 255) . ' ' . mb_substr(trim($surname), 0, 120);
    }

    private static function nameOf(?Person $person): string
    {
        return null !== $person ? $person->getGivenNames() . ' ' . $person->getSurname() : '';
    }

    private static function uidOf(?Person $person): ?string
    {
        return $person?->getUid();
    }

    // Without case, accents nor extra spaces
    private static function normalized(string $text): string
    {
        return u($text)->ascii()->lower()->collapseWhitespace()->trim()->toString();
    }
}
