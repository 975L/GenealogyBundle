<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Service\Implexes;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Twig\LineageExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

// The notable cases of the tree found by each import and written as facts (Fact::getRule()): a short life, an unknown father, an abandoned child, an old father, many unions, twins, a centenarian, a birth under the French Republican calendar, a union between close blood relatives; each added once, dated the day its person joined the tree, never written again, and removed when the tree no longer bears it out
class FactDetector
{
    // Every rule, as Fact::getRule() names it
    public const array RULES = ['short_life', 'unknown_father', 'abandoned', 'old_father', 'unions', 'twins', 'centenarian', 'republican', 'implex'];

    // Days of life at most for a short life
    public const int SHORT_LIFE = 30;

    // Age of the father at the birth from which it is told
    public const int OLD_FATHER = 60;

    // Unions from which they are told
    public const int UNIONS = 3;

    public const int CENTENARIAN = 100;

    // Civil degree at most of spouses related by blood, first cousins being 4
    public const int IMPLEX_DEGREE = 4;

    // The days the French Republican calendar was in use, from its decree to its end
    private const array REPUBLICAN_USE = ['1793-11-24', '1805-12-31'];

    // The first day of each year of the French Republican calendar, by its number
    private const array REPUBLICAN_YEARS = [1 => '1792-09-22', '1793-09-22', '1794-09-22', '1795-09-23', '1796-09-22', '1797-09-22', '1798-09-22', '1799-09-23', '1800-09-23', '1801-09-23', '1802-09-23', '1803-09-24', '1804-09-23', '1805-09-23'];

    // The months of the French Republican calendar, proper names in every language, the complementary days closing the year
    private const array REPUBLICAN_MONTHS = ['vendémiaire', 'brumaire', 'frimaire', 'nivôse', 'pluviôse', 'ventôse', 'germinal', 'floréal', 'prairial', 'messidor', 'thermidor', 'fructidor', 'sans-culottide'];

    private const array ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly TreeHistory $treeHistory,
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string $locale,
    ) {
    }

    // Brings the facts found in line with the tree as flushed: the new ones added, those no longer borne out removed, the others left as an editor may have written or hidden them
    public function detect(): void
    {
        $found = $this->find(FamilyTree::load($this->entityManager, true));
        $arrivals = $this->treeHistory->arrivalDays();
        $today = new \DateTimeImmutable('today');

        $kept = [];
        foreach ($this->entityManager->getRepository(Fact::class)->findAll() as $fact) {
            if (null === $fact->getRule()) {
                continue;
            }
            $key = $fact->getRule() . '|' . $fact->getXref();
            if (!isset($found[$key])) {
                $this->entityManager->remove($fact);

                continue;
            }
            $kept[$key] = true;
        }

        foreach (array_diff_key($found, $kept) as $case) {
            $day = max(array_map(static fn (string $xref): string => $arrivals[$xref] ?? '', $case['xrefs']));
            $this->entityManager->persist(new Fact()
                ->setRule($case['rule'])
                ->setXref($case['xrefs'][0])
                ->setPerson(mb_substr($case['person'], 0, 150))
                ->setContent($case['content'])
                ->setDate('' !== $day ? new \DateTimeImmutable($day) : $today));
        }
    }

    // The cases of a tree, keyed by rule and id of their person: the people they are about, the first being the one the fact is kept by, as named and what is told
    /** @return array<string, array{rule: string, xrefs: non-empty-list<string>, person: string, content: string}> */
    public function find(FamilyTree $tree): array
    {
        // The children of each family by the family each names, its own collection being stale while an import is writing it
        $siblings = [];
        foreach ($tree->people() as $person) {
            if (null !== $person->getParentFamily()) {
                $siblings[spl_object_id($person->getParentFamily())][] = $person;
            }
        }

        $found = [];
        foreach ($tree->people() as $person) {
            foreach ($this->cases($person, $tree, $siblings[spl_object_id($person->getParentFamily() ?? $person)] ?? []) as $rule => $content) {
                $found[$rule . '|' . $person->getXref()] = ['rule' => $rule, 'xrefs' => [$person->getXref()], 'person' => $person->getFullName(), 'content' => $content];
            }
        }

        foreach (Implexes::within($tree) as $implex) {
            $kinship = $implex['kinship'];
            if (null !== $kinship['degree'] && self::IMPLEX_DEGREE >= $kinship['degree']) {
                $found['implex|' . $kinship['person']->getXref()] = [
                    'rule' => 'implex',
                    'xrefs' => [$kinship['person']->getXref(), $kinship['other']->getXref()],
                    'person' => $kinship['person']->getFullName() . ' & ' . $kinship['other']->getFullName(),
                    'content' => $this->implex($kinship['person'], $kinship['other'], $kinship['relation'], $kinship['parameters'], $kinship['half']),
                ];
            }
        }

        return $found;
    }

    // What each rule tells of a person, among their brothers and sisters, the rules telling nothing left out
    /**
     * @param list<Person> $siblings
     *
     * @return array<string, string>
     */
    private function cases(Person $person, FamilyTree $tree, array $siblings): array
    {
        return array_filter([
            'short_life' => $this->shortLife($person),
            'unknown_father' => $this->unknownFather($person),
            'abandoned' => $this->abandoned($person),
            'old_father' => $this->oldFather($person),
            'unions' => $this->unions($person, $tree),
            'twins' => $this->twins($person, $siblings),
            'centenarian' => $this->centenarian($person),
            'republican' => $this->republican($person),
        ], static fn (?string $content): bool => null !== $content);
    }

    // A life of a month at most, both days known
    private function shortLife(Person $person): ?string
    {
        $birth = self::day($person->getBirthDate());
        $death = self::day($person->getDeathDate());
        if (null === $birth || null === $death || $death < $birth) {
            return null;
        }
        $days = (int) $birth->diff($death)->days;

        return self::SHORT_LIFE >= $days ? $this->trans('label.genealogy_fact_rule_short_life', ['%count%' => $days]) : null;
    }

    // A dead person whose parents are a mother alone: a living one may simply have a father the tree keeps private
    private function unknownFather(Person $person): ?string
    {
        $parents = $person->getParentFamily();

        return $person->isDeceased() && null !== $parents && null === $parents->getHusband() && null !== $parents->getWife() ? $this->trans('label.genealogy_fact_rule_unknown_father') : null;
    }

    // The first note telling an abandonment, by the words of the site's language, the note itself being what is told
    private function abandoned(Person $person): ?string
    {
        $words = array_filter(array_map(trim(...), explode('|', $this->trans('label.genealogy_fact_abandoned_keywords'))));
        foreach ($person->getNotes() as $note) {
            foreach ($words as $word) {
                if (false !== mb_stripos($note, $word)) {
                    return trim($note);
                }
            }
        }

        return null;
    }

    private function oldFather(Person $person): ?string
    {
        $age = self::age($person->getFather()?->getBirthDate(), $person->getBirthDate());

        return null !== $age && self::OLD_FATHER <= $age ? $this->trans('label.genealogy_fact_rule_old_father', ['%count%' => $age]) : null;
    }

    // Unions with a known spouse, a parent alone with their children telling none
    private function unions(Person $person, FamilyTree $tree): ?string
    {
        $count = \count(array_filter($tree->unions($person), static fn (array $union): bool => null !== $union['spouse']));

        return self::UNIONS <= $count ? $this->trans('label.genealogy_fact_rule_unions', ['%count%' => $count]) : null;
    }

    // The brothers and sisters of the same couple born the very same day, told as a twin brother or sister
    /** @param list<Person> $siblings */
    private function twins(Person $person, array $siblings): ?string
    {
        if (null === self::day($person->getBirthDate())) {
            return null;
        }
        $names = [];
        foreach ($siblings as $child) {
            if ($child !== $person && $child->getBirthDate() === $person->getBirthDate()) {
                $names[] = $child->getFullName();
            }
        }

        if ([] === $names) {
            return null;
        }
        $key = match ($person->getSex()) {
            Sex::Male => 'label.genealogy_fact_rule_twins_male',
            Sex::Female => 'label.genealogy_fact_rule_twins_female',
            Sex::Unknown => 'label.genealogy_fact_rule_twins',
        };

        return $this->trans($key, ['%names%' => implode(', ', $names)]);
    }

    private function centenarian(Person $person): ?string
    {
        $age = self::age($person->getBirthDate(), $person->getDeathDate());

        return null !== $age && self::CENTENARIAN <= $age ? $this->trans('label.genealogy_fact_rule_centenarian', ['%count%' => $age]) : null;
    }

    // A birth in France while the French Republican calendar was in use, told by its date in that calendar
    private function republican(Person $person): ?string
    {
        $birth = self::day($person->getBirthDate());
        if (null === $birth || $birth < new \DateTimeImmutable(self::REPUBLICAN_USE[0]) || $birth > new \DateTimeImmutable(self::REPUBLICAN_USE[1])) {
            return null;
        }
        foreach ($person->getEvents() as $event) {
            if ('BIRT' === $event->getKind() && str_contains((string) $event->getPlace()?->getName(), 'France')) {
                return $this->trans('label.genealogy_fact_rule_republican', ['%date%' => $this->republicanDate($birth)]);
            }
        }

        return null;
    }

    // A day in the French Republican calendar: "3 brumaire an XII"
    private function republicanDate(\DateTimeImmutable $day): string
    {
        $year = 1;
        foreach (self::REPUBLICAN_YEARS as $number => $start) {
            if (new \DateTimeImmutable($start) <= $day) {
                $year = $number;
            }
        }
        $index = (int) new \DateTimeImmutable(self::REPUBLICAN_YEARS[$year])->diff($day)->days;

        return $this->trans('label.genealogy_fact_republican_date', ['%day%' => $index % 30 + 1, '%month%' => self::REPUBLICAN_MONTHS[intdiv($index, 30)], '%year%' => self::ROMAN[$year]]);
    }

    // The tie of two spouses related by blood, named as their kinship pages name it
    /** @param array<string, int> $parameters */
    private function implex(Person $person, Person $other, string $relation, array $parameters, bool $half): string
    {
        $content = $this->trans('label.genealogy_fact_rule_implex', ['%relation%' => $this->trans(LineageExtension::key($relation, $person), $parameters), '%name%' => $other->getFullName()]);

        return $half ? $content . ' ' . $this->trans('label.genealogy_fact_rule_half') : $content;
    }

    // The years from a date to another, by their days when both are whole, by their years when both are plain; null when either is qualified or unknown
    private static function age(?string $from, ?string $to): ?int
    {
        $start = self::day($from);
        $end = self::day($to);
        if (null !== $start && null !== $end) {
            return $start <= $end ? $start->diff($end)->y : null;
        }
        if (null === $from || null === $to || 1 !== preg_match('/^\d{4}/', $from) || 1 !== preg_match('/^\d{4}/', $to)) {
            return null;
        }

        return (int) substr($to, 0, 4) - (int) substr($from, 0, 4);
    }

    // A whole date "1812-02-18", qualified or partial ones being none
    private static function day(?string $date): ?\DateTimeImmutable
    {
        return null !== $date && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? new \DateTimeImmutable($date) : null;
    }

    /** @param array<string, int|string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'genealogy', $this->locale);
    }
}
