<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Chart\ImplexCurve;
use c975L\GenealogyBundle\Chart\ImplexDrawing;
use c975L\GenealogyBundle\Chart\ImplexLayout;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeStatistics;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Attribute\AsTwigFunction;

// The kinship of two people, the unions of spouses related by blood, the implexes and the birthplaces of the ancestors of a person and the figures of the tree read from the templates, inside their cached fragments: the whole tree is read only when a fragment is drawn again
class LineageExtension
{
    public function __construct(
        private readonly Kinship $kinship,
        private readonly AncestorPlaces $ancestorPlaces,
        private readonly TreeStatistics $treeStatistics,
        private readonly TagAwareCacheInterface $cache,
        private readonly Implexes $implexes,
        private readonly ImplexDrawing $implexDrawing,
        private readonly AncestorImplexes $ancestorImplexes,
    ) {
    }

    /** @return array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}|null */
    #[AsTwigFunction('genealogy_kinship')]
    public function kinship(string $xref, string $otherXref): ?array
    {
        return $this->kinship->of($xref, $otherXref);
    }

    // The unions of spouses related by blood, the closest ties first, by the ids and names of the union and its spouses, kept until the next import so that a page drawing each union in its own fragment reads the tree only for a fragment drawn again
    /** @return list<array{union: string, spouses: list<array{xref: string, name: string}>}> */
    #[AsTwigFunction('genealogy_implex_unions')]
    public function implexUnions(): array
    {
        return $this->cache->get('c975l_genealogy_implex_unions', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return array_map(static fn (array $implex): array => [
                'union' => $implex['family']->getXref(),
                'spouses' => array_map(static fn (Person $spouse): array => ['xref' => $spouse->getXref(), 'name' => $spouse->getFullName()], [$implex['kinship']['person'], $implex['kinship']['other']]),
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

    /** @return array{person: Person, generations: list<array{generation: int, possible: int, known: int, distinct: int, completeness: float, implex: float, from: ?int, to: ?int}>, known: int, distinct: int, implex: float, repeats: list<array{person: Person, generation: int, numbers: list<int>}>}|null */
    #[AsTwigFunction('genealogy_ancestor_implexes')]
    public function ancestorImplexes(string $xref): ?array
    {
        return $this->ancestorImplexes->of($xref);
    }

    // The curve of the implexes of an ancestry laid out on a picture of this size
    /**
     * @param list<array{generation: int, possible: int, known: int, distinct: int, implex: float}> $generations
     *
     * @return array<string, mixed>
     */
    #[AsTwigFunction('genealogy_implex_curve')]
    public static function implexCurve(array $generations, int $width, int $height): array
    {
        return ImplexCurve::of($generations, $width, $height);
    }

    /** @return array{people: int, unions: int, surnames: int, firstYear: ?int, lastYear: ?int, longevity: list<array{century: int, average: float, count: int}>, marriage: list<array{century: int, men: ?float, women: ?float, count: int}>, children: list<array{century: int, average: float, count: int}>, firstNames: array{men: list<array{name: string, count: int}>, women: list<array{name: string, count: int}>}, surnameRanks: list<array{name: string, count: int}>, longestLives: list<array{person: Person, age: int}>} */
    #[AsTwigFunction('genealogy_statistics')]
    public function statistics(): array
    {
        return $this->treeStatistics->compute();
    }
}
