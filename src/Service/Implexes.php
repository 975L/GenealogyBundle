<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

// The unions of the tree whose spouses were already related by blood (implexes), found by the kinship of each couple, the closest ties first; the tree read once per request, a page drawing its unions one by one
class Implexes implements ResetInterface
{
    private ?FamilyTree $tree = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // Every union of spouses related by blood, read from the whole tree with the events their drawings date
    /** @return list<array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}> */
    public function all(): array
    {
        return self::within($this->tree());
    }

    // The union of this id with the kinship of its spouses, null when the tree holds no such union or its spouses are not related by blood
    /** @return array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}|null */
    public function of(string $xref): ?array
    {
        return self::find($this->tree(), $xref);
    }

    // Forgets the tree read, between two requests of a long-running process
    public function reset(): void
    {
        $this->tree = null;
    }

    // The whole tree with the events the drawings date, read on the first need of the request
    private function tree(): FamilyTree
    {
        return $this->tree ??= FamilyTree::load($this->entityManager, true);
    }

    // Every union of a tree whose spouses are related by blood, the lowest civil degree first, then in the order of the file
    /** @return list<array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}> */
    public static function within(FamilyTree $tree): array
    {
        $implexes = [];
        foreach ($tree->families() as $family) {
            $implex = self::tie($family, $tree);
            if (null !== $implex) {
                $implexes[] = $implex;
            }
        }
        usort($implexes, static fn (array $a, array $b): int => $a['kinship']['degree'] <=> $b['kinship']['degree']);

        return $implexes;
    }

    // The union of this id in a tree, when its spouses are related by blood
    /** @return array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}|null */
    public static function find(FamilyTree $tree, string $xref): ?array
    {
        foreach ($tree->families() as $family) {
            if ($family->getXref() === $xref) {
                return self::tie($family, $tree);
            }
        }

        return null;
    }

    // The kinship of the husband to the wife, when both are known and share an ancestor
    /** @return array{family: Family, kinship: array{person: Person, other: Person, relation: string, parameters: array<string, int>, degree: ?int, removed: int, half: bool, ancestors: list<Person>, personLine: list<Person>, otherLine: list<Person>}}|null */
    private static function tie(Family $family, FamilyTree $tree): ?array
    {
        $husband = $family->getHusband();
        $wife = $family->getWife();
        if (null === $husband || null === $wife || $husband === $wife) {
            return null;
        }
        $kinship = Kinship::between($husband, $wife, $tree);

        return [] === $kinship['ancestors'] ? null : ['family' => $family, 'kinship' => $kinship];
    }
}
