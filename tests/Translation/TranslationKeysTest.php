<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Translation;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Book\PersonRecords;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Entity\HistoryEntry;
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use c975L\GenealogyBundle\Enum\HistoryAction;
use c975L\GenealogyBundle\Gedcom\FactDetector;
use c975L\GenealogyBundle\Gedcom\GedcomDate;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Management\GenealogyGuidedProjectProvider;
use c975L\GenealogyBundle\Management\MenuProvider;
use c975L\GenealogyBundle\Media\DrawingFolders;
use c975L\GenealogyBundle\Service\AncestorReliability;
use c975L\GenealogyBundle\Service\DateChecks;
use c975L\GenealogyBundle\Service\Kinship;
use c975L\GenealogyBundle\Twig\DocumentExtension;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// Every key the code names is shipped in every language, and every key shipped is still named: read off the sources for the literal keys, off the providers for the keys they build
class TranslationKeysTest extends TestCase
{
    // The guided tours are spoken in these languages only, every other one falling back to French
    private const array NARRATION_LOCALES = ['fr', 'en', 'es'];

    /** @return iterable<string, array{string}> */
    public static function locales(): iterable
    {
        foreach (['fr', 'en', 'es', 'it', 'no', 'pt', 'sv', 'nl', 'de', 'fi', 'da', 'pl', 'el', 'cs', 'hu', 'ro', 'sk', 'bg', 'hr', 'sl', 'et', 'lv', 'lt', 'is'] as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('locales')]
    public function testEveryKeyIsShipped(string $locale): void
    {
        $catalogue = self::catalogue('genealogy', $locale);
        $narration = \in_array($locale, self::NARRATION_LOCALES, true) ? self::catalogue('genealogy_narration', $locale) : null;
        $book = self::catalogue('genealogy_book+intl-icu', $locale);
        $ui = self::catalogue('ui', $locale);

        foreach ($this->usedKeys() as $key) {
            if (null === $narration && str_starts_with($key, 'narration.')) {
                continue;
            }

            $domain = match (true) {
                str_starts_with($key, 'narration.') => $narration,
                str_starts_with($key, 'book.') => $book,
                str_ends_with($key, '_collection_source') => $ui,
                default => $catalogue,
            };
            $this->assertArrayHasKey($key, $domain, sprintf('"%s" is not shipped in %s.', $key, $locale));
        }
    }

    public function testEveryKeyShippedIsUsed(): void
    {
        $used = array_flip($this->usedKeys());
        foreach (['genealogy', 'genealogy_narration', 'genealogy_book+intl-icu', 'ui'] as $domain) {
            foreach (array_keys(self::catalogue($domain, 'en')) as $key) {
                $this->assertArrayHasKey($key, $used, sprintf('"%s" ships "%s", which nothing names any more.', $domain, $key));
            }
        }
    }

    // A language whose word for a female ancestor differs never gives it to a man, nor to a person whose sex is unknown
    #[TestWith(['bg'])]
    #[TestWith(['cs'])]
    #[TestWith(['de'])]
    #[TestWith(['es'])]
    #[TestWith(['fi'])]
    #[TestWith(['hr'])]
    #[TestWith(['is'])]
    #[TestWith(['it'])]
    #[TestWith(['lt'])]
    #[TestWith(['lv'])]
    #[TestWith(['pl'])]
    #[TestWith(['pt'])]
    #[TestWith(['sk'])]
    #[TestWith(['sl'])]
    #[TestWith(['sv'])]
    public function testAFemaleAncestorIsNamedApart(string $locale): void
    {
        $catalogue = self::catalogue('genealogy', $locale);

        $this->assertNotSame($catalogue['chart.kinship_ancestor_f'], $catalogue['chart.kinship_ancestor_m']);
        $this->assertNotSame($catalogue['chart.kinship_ancestor_f'], $catalogue['chart.kinship_ancestor_u']);
    }

    // The keys named in the sources, templates and service definitions, plus those the menu and the guided projects build
    /** @return list<string> */
    private function usedKeys(): array
    {
        $keys = [];
        $root = \dirname(__DIR__, 2);
        foreach ([...glob($root . '/src/*/*.php') ?: [], ...glob($root . '/src/*/*/*.php') ?: [], ...glob($root . '/templates/*/*.twig') ?: [], ...glob($root . '/templates/*/*/*.twig') ?: [], ...glob($root . '/config/*.yaml') ?: []] as $file) {
            preg_match_all("/['\"]((?:label|flash|description|narration)\\.[a-z0-9_]*genealogy[a-z0-9_]*|chart\\.[a-z0-9_]+|book\\.[a-z_]+)['\"]/", (string) file_get_contents($file), $matches);
            $keys = [...$keys, ...$matches[1]];
        }

        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('ROLE_ADMIN');
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/');
        $adminUrlGenerator = $this->createStub(AdminUrlGeneratorInterface::class);
        $adminUrlGenerator->method('unsetAll')->willReturnSelf();
        $adminUrlGenerator->method('setController')->willReturnSelf();
        $adminUrlGenerator->method('setAction')->willReturnSelf();
        $adminUrlGenerator->method('generateUrl')->willReturn('/');
        $keys = [...$keys, ...self::builtKeys()];
        foreach (new GenealogyGuidedProjectProvider($configService, $urlGenerator, $adminUrlGenerator)->getGuidedProjects() as $project) {
            $keys[] = $project['label'];
            $keys[] = $project['description'];
            foreach ($project['steps'] as $step) {
                array_push($keys, $step['label'], $step['description'], $step['narration']);
            }
        }
        foreach (new MenuProvider($configService)->getMenus() as $menu) {
            $keys[] = $menu['narration'] ?? '';
        }

        // A key the sources only start, completed at run time, is no key of its own
        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => '' !== $key && !str_ends_with($key, '_'))));
    }

    // Keys the pages build from bundle constants: events, qualifiers, reliability, kinship, proof births, saves, records, history
    /** @return list<string> */
    private static function builtKeys(): array
    {
        // The civil records a cover sheet names (see PersonRecords)
        $keys = array_map(static fn (string $kind): string => 'book.record_' . $kind, array_keys(PersonRecords::EVENTS));

        // What the PDF and the zip are named after (see DocumentName), the A4 sheets under the word of their poster
        foreach ([...ChartStore::CHARTS, ChartStore::IMPLEXES, ChartStore::IMPLEX, ChartStore::COVER_SHEET] as $kind) {
            $keys[] = 'chart.file_' . str_replace('-', '_', DrawingFolders::of($kind));
        }
        $keys[] = 'chart.file_documents';

        // The events and qualifiers the pages name by their GEDCOM tag (see GenealogyExtension::date())
        foreach ([...RecordMapper::PERSON_EVENTS, ...RecordMapper::FAMILY_EVENTS] as $kind) {
            $keys[] = 'event.' . $kind;
        }
        foreach ([...GedcomDate::QUALIFIERS, 'between_open', 'from_open'] as $qualifier) {
            $keys[] = 'date.' . $qualifier;
            $keys[] = 'date_short.' . $qualifier;
        }
        $keys[] = 'date.from_day';
        $keys[] = 'date.from_open_day';

        $keys = [...$keys, ...self::pageKeys()];

        // The rules of the facts an import finds, named on their screen (see GenealogyFactCrudController), and the groups of a day of the whole tree's history (see collection/history.html.twig)
        foreach (FactDetector::RULES as $rule) {
            $keys[] = 'label.genealogy_fact_rule_name_' . $rule;
        }
        foreach (['added', 'changed', 'removed'] as $group) {
            $keys[] = 'label.genealogy_history_people_' . $group;
        }

        // The kinds of event Gramps types in English (see GenealogyExtension::label())
        foreach (GenealogyExtension::GRAMPS_TYPES as $type) {
            $keys[] = 'event_type.' . $type;
        }

        // The kinds of another name (see GenealogyExtension::nameLabel())
        foreach ([...RecordMapper::NAME_TYPES, 'other'] as $type) {
            $keys[] = 'name_type.' . $type;
        }

        return $keys;
    }

    // The keys of the pages built from the bundle's constants: lives, reliability, kinship, saves, history and missing records
    /** @return list<string> */
    private static function pageKeys(): array
    {
        $keys = [];
        // Whose an event of a life is (see LifeLine)
        foreach (['father', 'mother', 'spouse_m', 'spouse_f', 'spouse_u', 'child_m', 'child_f', 'child_u', 'with'] as $tie) {
            $keys[] = 'life.' . $tie;
        }
        // The levels and dates to check the reliability page names (see AncestorReliability), with those of the tree checks (see DateChecks)
        foreach (AncestorReliability::LEVELS as $level) {
            $keys[] = 'chart.reliability_level_' . $level;
        }
        foreach (DateChecks::ISSUES as $issue) {
            $keys[] = 'chart.reliability_issue_' . $issue;
        }
        // The ties the kinship page names for the sex of the person (see Kinship)
        foreach (Kinship::RELATIONS as $relation) {
            foreach (Kinship::SEXES as $sex) {
                $keys[] = 'chart.kinship_' . $relation . '_' . $sex;
            }
        }
        // The births proving a union of relatives, named for the sex of the child (see ImplexProofs)
        foreach (Kinship::SEXES as $sex) {
            $keys[] = 'chart.implex_birth_' . $sex;
        }
        // The formats of the saves whose use the block tells (see DocumentExtension)
        foreach (DocumentExtension::FORMATS as $format) {
            $keys[] = 'label.genealogy_export_' . $format;
        }
        // What the history of a sheet names, an event by its own tag (see HistoryEntry)
        foreach (HistoryAction::cases() as $action) {
            $keys[] = 'label.genealogy_history_action_' . $action->value;
        }
        foreach ([...array_diff(HistoryEntry::KINDS, [HistoryEntry::EVENT]), 'union'] as $kind) {
            $keys[] = 'label.genealogy_history_kind_' . $kind;
        }
        // The records the missing sources name by their kind (see MissingSources)
        foreach (UnfoundRecord::KINDS as $kind) {
            array_push($keys, 'missing_source.' . $kind, 'missing_source.kind_' . $kind);
        }

        return $keys;
    }

    /** @return array<string, string> */
    private static function catalogue(string $domain, string $locale): array
    {
        $xml = simplexml_load_file(\dirname(__DIR__, 2) . '/translations/' . $domain . '.' . $locale . '.xlf');
        $catalogue = [];
        foreach ($xml->file->body->{'trans-unit'} ?? [] as $unit) {
            $catalogue[(string) $unit->source] = (string) $unit->target;
        }

        return $catalogue;
    }
}
