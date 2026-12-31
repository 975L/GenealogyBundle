<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Mcp\McpToolProviderInterface;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeStatistics;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// Read-only MCP tree insights as members see them: kinship, related spouses, implexes, birth places and tree figures
class LineageMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Kinship $kinship,
        private readonly Implexes $implexes,
        private readonly AncestorPlaces $ancestorPlaces,
        private readonly AncestorImplexes $ancestorImplexes,
        private readonly TreeStatistics $treeStatistics,
        private readonly McpGuard $guard,
        private readonly TagAwareCacheInterface $cache,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'genealogy_lineage';
    }

    public function getMcpInstructions(): string
    {
        return 'The kinship of two people, the namesakes of a person, the unions of spouses already related by blood, the implexes and the birthplaces of the ancestors of a person and the figures of the tree are worked out from the tree as the last import left it, as the site shows them to members.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_kinship', 'Kinship of two people', 'How the person of the first id (uid, or id in the file) is related by blood to the person of the second, through their closest common ancestors: the relation (' . implode(', ', ['self', 'none', ...Kinship::RELATIONS]) . '), read as "the first is the <relation> of the second", with "generations" for a far ancestor, descendant, sibling of an ancestor or descendant of a sibling and "degree" for a cousin beyond the second; the civil degree of kinship, the generations apart of two cousins (removed), the common ancestors, and the two lines from each person up to the child of those ancestors. Spouses with no blood tie are "spouse"; "half" tells a tie through one common ancestor only, by two of their unions.', $this->kinshipOf(...));
        yield new McpTool('genealogy_homonyms', 'Namesakes of a person', 'The people named like a person, as their sheet lists them: "names", those of the same surname sharing any given name, and "ancestors", their ancestors of the same first given name whatever the surname, the nearest first, someone in both told there only; each with the relation read as "the namesake is the <relation> of the person" (same names and figures as genealogy_kinship) and the generations apart of cousins (removed).', $this->homonymsOf(...));
        yield new McpTool('genealogy_implexes', 'Unions between relatives', 'The unions of the tree whose spouses were already related by blood (implexes), the lowest civil degree first: the union id, the husband and the wife, the relation read as "the husband is the <relation> of the wife" (same names and figures as genealogy_kinship), whether the tie goes through one common ancestor only by two of their unions (half), the civil degree, the generations apart, the common ancestors and the two lines from each spouse up to the child of those ancestors. Each union has a drawing members open as PDF at /implexes/<union id>.pdf.', $this->implexesOf(...));
        yield new McpTool('genealogy_ancestor_implexes', 'Implexes of the ancestors', 'How far the ancestors of a person fold onto themselves, an ancestor reached through several lines holding several Sosa numbers: per generation (the person being generation 1) the places of a full tree (possible), the Sosa numbers known, the different people filling them, the completeness and implex rates in percent and the first and last years of birth known; the same figures for the whole tree; and the ancestors holding several numbers, by their first one, with their generation and numbers; and the couples of ancestors already related by blood those come from (unions), told as in genealogy_implexes from the nearest, with their child on the line, its generation and their further ties (other_ties, read by the shortest line of each spouse to an ancestor only: one by a longer line may be missing). Members read it as a PDF at /ancetres/<id>/implexes.', $this->implexesOfAncestors(...));
        yield new McpTool('genealogy_ancestor_places', 'Birthplaces of the ancestors', 'Where the ancestors of a person were born, generation after generation (the person being generation 1), each with their Sosa number, birth year and place with its coordinates when known; and the places gathering them with the generations born there, the order of the first ancestor born there.', $this->placesOf(...));
        yield new McpTool('genealogy_statistics', 'Statistics of the tree', 'The figures of the whole tree, computed once per import: how many people, unions and surnames, the first and last years of birth, the average age at death by century of birth, the average age of husbands and wives at marriage and the average number of children per union by century, the unions holding one child only left out as links of a line whose siblings were never searched for (each century named by its first year, with how many were counted), the first names of men and women and the surnames most borne, and the longest lives; a figure only counts the people whose dates make it plausible, a date only bounded ("before 1961") giving no age.', $this->statistics(...));
    }

    // The kinship of two people, null figures left out
    /** @return array<string, mixed> */
    public function kinshipOf(string $xref, string $other): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $kinship = $this->kinship->of($this->person($xref)->getUid(), $this->person($other)->getUid()) ?? throw new ToolCallException(sprintf('Nobody has the id "%s" or "%s".', $xref, $other));

        return self::tie($kinship);
    }

    // The homonyms of a person by id and name, with what each is to them
    /** @return array<string, mixed> */
    public function homonymsOf(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $person = $this->person($xref);
        $homonyms = $this->kinship->homonyms($person->getUid()) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));
        $told = static fn (array $homonym): array => [...self::identity($homonym['person']), 'relation' => $homonym['relation'], ...self::figures($homonym['parameters']), 'removed' => $homonym['removed']];

        return [
            'person' => self::identity($person),
            'names' => array_map($told, $homonyms['names']),
            'ancestors' => array_map($told, $homonyms['ancestors']),
        ];
    }

    // The unions of spouses related by blood, each told as the kinship of the husband to the wife, kept until the next import since the whole tree is read for them
    /** @return list<array<string, mixed>> */
    public function implexesOf(): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        return $this->cache->get('c975l_genealogy_implexes', function (ItemInterface $item): array {
            $item->tag(TreeCacheInvalidator::CACHE_TAG);

            return array_map(static fn (array $implex): array => [
                'union' => $implex['family']->getXref(),
                ...self::tie($implex['kinship']),
            ], $this->implexes->all());
        });
    }

    // The implexes of the ancestors of a person, the ancestors and the related couples by id and name
    /** @return array<string, mixed> */
    public function implexesOfAncestors(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $implexes = $this->ancestorImplexes->of($this->person($xref)->getUid()) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));

        return [
            ...$implexes,
            'person' => self::identity($implexes['person']),
            'repeats' => array_map(static fn (array $repeat): array => [...self::identity($repeat['person']), 'generation' => $repeat['generation'], 'sosa' => $repeat['numbers']], $implexes['repeats']),
            'unions' => array_map(static fn (array $union): array => [
                'child' => self::identity($union['child']),
                'generation' => $union['generation'],
                ...self::tie($union['kinship']),
                'other_ties' => array_map(self::lines(...), $union['others']),
            ], $implexes['unions']),
        ];
    }

    // The birthplaces of the ancestors of a person
    /** @return array<string, mixed> */
    public function placesOf(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $ancestry = $this->ancestorPlaces->of($this->person($xref)->getUid()) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));

        return [
            'person' => self::identity($ancestry['person']),
            'generations' => array_map(static fn (array $generation): array => [
                'generation' => $generation['generation'],
                'ancestors' => array_map(static fn (array $ancestor): array => ['sosa' => $ancestor['number'], ...self::identity($ancestor['person']), 'year' => $ancestor['year'], 'place' => null === $ancestor['place'] ? null : self::place($ancestor['place'])], $generation['ancestors']),
            ], $ancestry['generations']),
            'places' => array_map(static fn (array $item): array => [...self::place($item['place']), 'generations' => $item['generations'], 'ancestors' => \count($item['ancestors'])], $ancestry['places']),
        ];
    }

    // The figures of the tree, computed once per import, the people of the longest lives by their id and name
    /** @return array<string, mixed> */
    public function statistics(): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        $statistics = $this->treeStatistics->compute();
        $statistics['longestLives'] = array_map(static fn (array $life): array => [...self::identity($life['person']), 'age' => $life['age']], $this->treeStatistics->people($statistics['longestLives']));

        return $statistics;
    }

    // A kinship told over MCP, its people by id and name
    /**
     * @param array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>} $kinship
     *
     * @return array<string, mixed>
     */
    private static function tie(array $kinship): array
    {
        return [
            'person' => self::identity($kinship['person']),
            'other' => self::identity($kinship['other']),
            'relation' => $kinship['relation'],
            ...self::figures($kinship['parameters']),
            'half' => $kinship['half'],
            'civil_degree' => $kinship['degree'],
            'removed' => $kinship['removed'],
            ...self::lines($kinship),
        ];
    }

    // The common ancestors of a tie and the two lines up to their children, by id and name
    /**
     * @param array{ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>, ...} $tie
     *
     * @return array<string, list<array{uid: string, xref: string, name: string}>>
     */
    private static function lines(array $tie): array
    {
        return [
            'common_ancestors' => array_map(self::identity(...), $tie['ancestors']),
            'person_line' => array_map(self::identity(...), $tie['personLine']),
            'other_line' => array_map(self::identity(...), $tie['otherLine']),
        ];
    }

    // The figures of a relation by their bare name, "generations" rather than "%generations%"
    /**
     * @param array<string, int> $parameters
     *
     * @return array<string, int>
     */
    private static function figures(array $parameters): array
    {
        return array_combine(array_map(static fn (string $name): string => trim($name, '%'), array_keys($parameters)), $parameters);
    }

    /** @return array{uid: string, xref: string, name: string} */
    private static function identity(Person $person): array
    {
        return ['uid' => $person->getUid(), 'xref' => $person->getReference(), 'name' => $person->getFullName()];
    }

    /** @return array{name: string, latitude: ?float, longitude: ?float} */
    private static function place(Place $place): array
    {
        return ['name' => $place->getName(), 'latitude' => $place->getLatitude(), 'longitude' => $place->getLongitude()];
    }
}
