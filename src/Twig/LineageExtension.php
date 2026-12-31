<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Chart\ImplexDrawing;
use c975L\GenealogyBundle\Chart\ImplexLayout;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeStatistics;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Attribute\AsTwigFunction;

// Kinship, related spouses, birthplaces and figures for templates inside cached fragments, tree read only on redraw
class LineageExtension
{
    public function __construct(
        private readonly Kinship $kinship,
        private readonly AncestorPlaces $ancestorPlaces,
        private readonly TreeStatistics $treeStatistics,
        private readonly TagAwareCacheInterface $cache,
        private readonly Implexes $implexes,
        private readonly ImplexDrawing $implexDrawing,
    ) {
    }

    /** @return array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}|null */
    #[AsTwigFunction('genealogy_kinship')]
    public function kinship(string $xref, string $otherXref): ?array
    {
        return $this->kinship->of($xref, $otherXref);
    }

    // The people named like a person with their kinship, none for someone the tree no longer holds
    /** @return array{names: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>, ancestors: list<array{person: Person, relation: string, parameters: array<string, int>, removed: int}>} */
    #[AsTwigFunction('genealogy_homonyms')]
    public function homonyms(Person $person): array
    {
        return $this->kinship->homonyms($person->getUid()) ?? ['names' => [], 'ancestors' => []];
    }

    // Related-spouse unions, closest first, ids and names cached until next import so only a redrawn fragment reads the tree
    /** @return list<array{union: string, spouses: list<array{xref: string, uid: string, name: string}>}> */
    #[AsTwigFunction('genealogy_implex_unions')]
    public function implexUnions(): array
    {
        return $this->cache->get('c975l_genealogy_implex_unions', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return array_map(static fn (array $implex): array => [
                'union' => $implex['family']->getXref(),
                'spouses' => array_map(static fn (Person $spouse): array => ['xref' => $spouse->getXref(), 'uid' => $spouse->getUid(), 'name' => $spouse->getFullName()], [$implex['kinship']['person'], $implex['kinship']['other']]),
            ], $this->implexes->all());
        });
    }

    // The union of this id with the kinship of its spouses, null when its spouses are not related by blood
    /** @return array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}|null */
    #[AsTwigFunction('genealogy_implex')]
    public function implex(string $xref): ?array
    {
        return $this->implexes->of($xref);
    }

    // The drawing of a union of relatives and the records proving it
    /**
     * @param array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}} $implex
     *
     * @return array{layout: ImplexLayout, proofs: list<array{text: string, date: ?string, url: ?string}>}
     */
    #[AsTwigFunction('genealogy_implex_drawing')]
    public function implexDrawing(array $implex): array
    {
        return ['layout' => $this->implexDrawing->layout($implex['family'], $implex['kinship']), 'proofs' => $this->implexDrawing->proofs($implex['family'], $implex['kinship'])];
    }

    // The name of the tie of a person to another, the member on a sheet, with its translation key for the sex of the person, kept until the next import since it is asked at every page they open
    /** @return array{relation: string, parameters: array<string, int>, key: string}|null */
    #[AsTwigFunction('genealogy_kinship_with')]
    public function kinshipWith(string $xref, string $otherXref): ?array
    {
        return $this->cache->get('c975l_genealogy_kinship_with_' . hash('xxh128', $xref . '|' . $otherXref), function (ItemInterface $item) use ($xref, $otherXref): ?array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);
            $kinship = $this->kinship->of($xref, $otherXref);

            return null === $kinship ? null : ['relation' => $kinship['relation'], 'parameters' => $kinship['parameters'], 'key' => self::key($kinship['relation'], $kinship['person'])];
        });
    }

    // The translation key naming a tie for the sex of the person it describes
    #[AsTwigFunction('genealogy_kinship_key')]
    public static function key(string $relation, Person $person): string
    {
        return 'chart.kinship_' . $relation . '_' . match ($person->getSex()) {
            Sex::Male => 'm',
            Sex::Female => 'f',
            Sex::Unknown => 'u',
        };
    }

    /** @return array{person: Person, generations: list<array{generation: int, tone: int, ancestors: list<array{number: int, person: Person, place: ?Place, year: ?int}>}>, places: list<array{place: Place, generations: list<int>, ancestors: list<array{number: int, generation: int, person: Person, year: ?int}>}>}|null */
    #[AsTwigFunction('genealogy_ancestor_places')]
    public function ancestorPlaces(string $xref): ?array
    {
        return $this->ancestorPlaces->of($xref);
    }

    // The figures of the tree, computed once per import, the people of the longest lives read back for the page to name them with their dates
    /** @return array<string, mixed> */
    #[AsTwigFunction('genealogy_statistics')]
    public function statistics(): array
    {
        $statistics = $this->treeStatistics->compute();
        $statistics['longestLives'] = $this->treeStatistics->people($statistics['longestLives']);

        return $statistics;
    }
}
