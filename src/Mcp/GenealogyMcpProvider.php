<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Mcp;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Mcp\McpToolProviderInterface;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\ImportChecks;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Service\AncestorReliability;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\MediaPeople;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Component\Filesystem\Filesystem;

// The tree on the site's MCP endpoint, read as a member reads it, and the ties between accounts and sheets written as an administrator does on the back office; the tree itself is only ever written by an import of the genealogy software's GEDCOM
class GenealogyMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    // Media a list gives at most, one page of them
    public const int MEDIA_LIMIT = 50;

    // The titles of the sources by their id, read once for the person asked
    /** @var array<string, string> */
    private array $sources = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonSearch $personSearch,
        private readonly SurnameIndex $surnameIndex,
        private readonly PlaceDirectory $placeDirectory,
        private readonly GenealogyExtension $genealogyExtension,
        private readonly McpGuard $guard,
        private readonly MediaPeople $mediaPeople,
        private readonly GedcomStore $gedcomStore,
        private readonly ImportChecks $importChecks,
        private readonly AncestorReliability $ancestorReliability,
        private readonly TreeCalendar $treeCalendar,
        private readonly DocumentLibrary $documentLibrary,
        private readonly ManagerRegistry $registry,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'genealogy';
    }

    public function getMcpInstructions(): string
    {
        return 'The tree is a read-only copy of the GEDCOM the genealogy software exports: an agent reads its people by their uid, fixed on the site whatever id the next file gives them, or by their id in that software ("I0001"), a correction going into the software then a new import, from the back office, the inbox folder or genealogy_import. An account of the site is tied to the person it is in the tree by the member on « Who are you? » or by an administrator, which an agent may also do, the member then finding their own family on the site. A relative without an account is invited by email with config_invitation_send, its target "genealogy_person" and its reference the uid of the person: the account they open is tied to that sheet. The media (scans, photos) are listed with their transcription, the note written on them or on the citation carrying them in the genealogy software, else the text file written beside them, and the people they are attached to.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_person_search', 'Find people', 'The people whose names, the other ones included (maiden name, nickname), or id hold every word given, whatever the accents or case, 100 at most: uid (the lasting id, which survives a renumbering of the file), id in the file, name and life span of each.', $this->search(...));
        yield new McpTool('genealogy_person_get', 'Person', 'A person by their uid or their id in the file: name, sex, life span, other names with their kind (null when unknown), events with their dates, places, addresses, notes and sources, parents, unions with their children and sources, notes, the sources cited, links, associations (godparents, witnesses) by id, and media with their transcription.', $this->get(...));
        yield new McpTool('genealogy_reliability', 'Reliability of the ancestors', 'How well the ancestors of a person are proven, generation after generation, each by Sosa number with its level: "proven" (a citation carries a scan or the highest certainty, QUAY 3), "sourced" (other citations) or "unsourced"; how many are known and proven per generation; and the dates to check (death_before_birth, too_old, parent_too_young, mother_too_old, born_after_death) with the age or year they give.', $this->reliability(...));
        yield new McpTool('genealogy_agenda', 'Agenda', 'The births, marriages and deaths that happened on a month (1-12) of any year, or on one day of it, as the agenda of the site shows them: month, day, kind (BIRT, MARR, DEAT), year, place and the people concerned, the couple for a marriage.', $this->agenda(...));
        yield new McpTool('genealogy_surname_list', 'Surnames', 'Every surname of the tree with how many people bear it, in alphabetical order.', $this->surnames(...));
        yield new McpTool('genealogy_place_list', 'Places', 'Every place of the tree with its coordinates when known and how many events happened there.', $this->places(...));
        yield new McpTool('genealogy_media_list', 'Media', 'The media of the tree (scans, photos), 50 a page in the order of their path: id in the tree, path, title, transcription and the people each is attached to, those of a family being its couple; only the media with no transcription yet when asked.', $this->media(...));
        yield new McpTool('genealogy_import_status', 'Last import', 'When the tree was last imported and what it holds: people, families, media and places.', $this->importStatus(...));
        yield new McpTool('genealogy_account_list', 'Accounts and sheets', 'The accounts tied to a person of the tree: account id, its identifier, the person\'s uid and name.', $this->accounts(...));
        yield new McpTool('genealogy_import', 'Import the tree', 'Imports a GEDCOM 5.5.1 given whole as text, exported by any genealogy software, as the tree of the site, exactly as the back-office screen does: a file identical to the last one changes nothing, one holding nobody is refused, the people and media it no longer holds are removed. Returns what was imported, with the paths of the media whose file is not in the media folder ("missing").', $this->import(...), true);
        yield new McpTool('genealogy_import_checks', 'People to check', 'The people an import paired with doubt, still waiting for an answer, the latest import first: log and index naming the pair, importedAt, kind ("kept": someone kept on their id in the file whose names, birth or parents changed; "replaced": someone created beside someone removed who looks alike), the person now (uid, xref, name) and the one before (formerUid, formerXref, formerName).', $this->checks(...));
        yield new McpTool('genealogy_import_check_resolve', 'Answer a pair to check', 'Answers a pair genealogy_import_checks lists, as the back-office screen does: "same" for one person, who gets back the uid of the one removed with what was tied to it (account, facts, records searched for in vain), the history no longer telling one gone and one come; "different" for two people, the one kept on their id taking a uid of their own while the former uid stays with what was tied to it. Returns the uid the person holds then.', $this->resolveCheck(...), true);
        yield new McpTool('genealogy_account_set', 'Tie an account', 'Ties an account, given by its identifier, to the person of the tree given by their uid or their id in the file, replacing the person it was tied to.', $this->setAccount(...), true);
    }

    /** @return list<array{uid: string, xref: string, name: string, years: string}> */
    public function search(string $query): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        return array_map($this->summary(...), $this->personSearch->search($query));
    }

    /** @return array<string, mixed> */
    public function get(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $tree = FamilyTree::load($this->entityManager);
        $person = $tree->named($xref) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));
        $this->sources = [];
        foreach ($this->entityManager->getRepository(Source::class)->findAll() as $source) {
            $this->sources[$source->getXref()] = $source->getTitle();
        }

        return [
            ...$this->summary($person),
            'sex' => $person->getSex()->value,
            'otherNames' => array_map(static fn (array $name): array => ['type' => $name['type'], 'name' => Person::writtenName($name['givenNames'], $name['surname'])], $person->getOtherNames()),
            'events' => array_map($this->event(...), $person->getEvents()->toArray()),
            'parents' => array_map($this->summary(...), array_values(array_filter([$person->getFather(), $person->getMother()]))),
            'unions' => array_map(fn (array $union): array => [
                'spouse' => null !== $union['spouse'] ? $this->summary($union['spouse']) : null,
                'events' => array_map($this->event(...), $union['family']->getEvents()->toArray()),
                'children' => array_map($this->summary(...), array_values($union['family']->getChildren()->toArray())),
                'sources' => $this->citations($union['family']->getCitations()),
            ], $tree->unions($person)),
            'notes' => $person->getNotes(),
            'sources' => $this->citations($person->getCitations()),
            'links' => $person->getLinks(),
            'associations' => $person->getAssociations(),
            'media' => array_map(fn ($media): array => ['path' => $media->getPath(), 'title' => $media->getTitle(), 'transcription' => $this->transcription($media)], $person->getMedia()->toArray()),
        ];
    }

    // A GEDCOM imported as on the back-office screen, from a file of its own the store copies before reading
    /**
     * @param string $gedcom the whole GEDCOM file, as text
     * @param bool   $force  imports even a file identical to the last one
     *
     * @return array{unchanged: bool, counts: array<string, int>, removed: int, missing: list<string>}
     */
    public function import(string $gedcom, bool $force = false): array
    {
        $this->guard->role('site-role-admin', 'This account may not import the tree.');
        $file = (string) tempnam(sys_get_temp_dir(), 'genealogy-mcp-');
        try {
            file_put_contents($file, $gedcom);
            $report = $this->gedcomStore->replace($file, $force);
        } catch (InvalidGedcomException | ImportBusyException $exception) {
            throw new ToolCallException($exception->getMessage());
        } finally {
            new Filesystem()->remove($file);
        }

        return ['unchanged' => $report->unchanged, 'counts' => $report->counts, 'removed' => $report->removed, 'missing' => $report->missing];
    }

    /** @return list<array<string, int|string>> */
    public function checks(): array
    {
        $this->guard->role('site-role-admin', 'This account may not read the imports.');

        return array_map(static fn (array $check): array => ['importedAt' => $check['importedAt']->format(\DATE_ATOM)] + $check, $this->importChecks->open());
    }

    /** @return array{uid: string} */
    public function resolveCheck(int $log, int $index, string $answer): array
    {
        $this->guard->role('site-role-admin', 'This account may not import the tree.');
        try {
            return ['uid' => $this->importChecks->resolve($log, $index, $answer)];
        } catch (\InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage());
        }
    }

    /** @return array{generations: list<array{generation: int, possible: int, known: int, proven: int, ancestors: list<array{number: int, uid: string, xref: string, name: string, years: string, level: string}>}>, issues: list<array{number: int, uid: string, xref: string, name: string, issue: string, age: ?int, year: ?int}>} */
    public function reliability(string $xref): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $reliability = $this->ancestorReliability->of($this->person($xref)->getUid()) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));

        return [
            'generations' => array_map(fn (array $generation): array => [
                ...$generation,
                'ancestors' => array_map(fn (array $ancestor): array => ['number' => $ancestor['number'], ...$this->summary($ancestor['person']), 'level' => $ancestor['level']], $generation['ancestors']),
            ], $reliability['generations']),
            'issues' => array_map(fn (array $issue): array => [
                'number' => $issue['number'],
                'uid' => $issue['person']->getUid(),
                'xref' => $issue['person']->getReference(),
                'name' => $issue['person']->getFullName(),
                'issue' => $issue['issue'],
                'age' => $issue['parameters']['%age%'] ?? null,
                'year' => $issue['parameters']['%year%'] ?? null,
            ], $reliability['issues']),
        ];
    }

    /** @return list<array{month: ?int, day: ?int, kind: string, year: ?int, place: ?string, people: list<array{uid: string, xref: string, name: string, years: string}>}> */
    public function agenda(int $month, ?int $day = null): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        if ($month < 1 || $month > 12 || (null !== $day && ($day < 1 || $day > 31))) {
            throw new ToolCallException('The month goes from 1 to 12 and the day from 1 to 31.');
        }

        return array_map(fn (Event $event): array => [
            'month' => $event->getMonth(),
            'day' => $event->getDay(),
            'kind' => $event->getKind(),
            'year' => $event->getYear(),
            'place' => $event->getPlace()?->getName(),
            'people' => array_map($this->summary(...), TreeCalendar::people($event)),
        ], $this->treeCalendar->of($month, $day));
    }

    /** @return list<array{surname: string, count: int}> */
    public function surnames(): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        return array_merge([], ...array_values($this->surnameIndex->letters()));
    }

    /** @return list<array{id: ?int, name: string, latitude: ?float, longitude: ?float, events: int}> */
    public function places(): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');

        return array_map(static fn (array $item): array => [
            'id' => $item['place']->getId(),
            'name' => $item['place']->getName(),
            'latitude' => $item['place']->getLatitude(),
            'longitude' => $item['place']->getLongitude(),
            'events' => $item['events'],
        ], $this->placeDirectory->all());
    }

    // The media of the tree, one page of them, with their transcription and the people each is attached to
    /**
     * @param int  $page          page of 50 media, from 1
     * @param bool $untranscribed only the media with no transcription yet, in the genealogy software nor beside their file
     *
     * @return array{page: int, pages: int, total: int, items: list<array<string, mixed>>}
     */
    public function media(int $page = 1, bool $untranscribed = false): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $page = max(1, $page);

        // Every media read with its transcription, a few hundred at most, the filter on it being out of reach of a query
        /** @var list<Media> $all */
        $all = $this->entityManager->createQueryBuilder()->select('m')->from(Media::class, 'm')->orderBy('m.path')->addOrderBy('m.id')->getQuery()->getResult();
        $transcriptions = [];
        foreach ($all as $item) {
            $transcriptions[(int) $item->getId()] = $this->transcription($item);
        }
        if ($untranscribed) {
            $all = array_values(array_filter($all, static fn (Media $item): bool => null === $transcriptions[(int) $item->getId()]));
        }
        $media = \array_slice($all, ($page - 1) * self::MEDIA_LIMIT, self::MEDIA_LIMIT);
        $people = $this->mediaPeople->of($media);

        return [
            'page' => $page,
            'pages' => (int) ceil(\count($all) / self::MEDIA_LIMIT),
            'total' => \count($all),
            'items' => array_map(fn (Media $item): array => [
                'xref' => $item->getXref(),
                'path' => $item->getPath(),
                'title' => $item->getTitle(),
                'transcription' => $transcriptions[(int) $item->getId()],
                'people' => array_map($this->summary(...), $people[(int) $item->getId()] ?? []),
            ], $media),
        ];
    }

    /** @return array{importedAt: ?string, counts: array<string, int>} */
    public function importStatus(): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $log = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['importedAt' => \SortDirection::Descending]);

        return ['importedAt' => $log?->getImportedAt()->format(\DATE_ATOM), 'counts' => $log?->getCounts() ?? []];
    }

    /** @return list<array{account: ?int, identifier: ?string, uid: ?string, name: ?string}> */
    public function accounts(): array
    {
        $this->guard->role('site-role-admin', 'This account may not manage the accounts.');
        $identifiers = [];
        foreach ($this->registry->getManager()->getRepository(UserInterface::class)->findAll() as $user) {
            $identifiers[(int) $user->getId()] = $user->getUserIdentifier();
        }

        return array_map(fn (Account $account): array => [
            'account' => $account->getUserId(),
            'identifier' => $identifiers[(int) $account->getUserId()] ?? null,
            'uid' => $account->getUid(),
            'name' => null !== $account->getUid() ? $this->entityManager->getRepository(Person::class)->findOneBy(['uid' => $account->getUid()])?->getFullName() : null,
        ], $this->entityManager->getRepository(Account::class)->findBy([], ['id' => \SortDirection::Ascending]));
    }

    /** @return array{account: int, identifier: string, uid: string, name: string} */
    public function setAccount(string $identifier, string $xref): array
    {
        $this->guard->role('site-role-admin', 'This account may not manage the accounts.');
        $user = null;
        foreach ($this->registry->getManager()->getRepository(UserInterface::class)->findAll() as $candidate) {
            if ($identifier === $candidate->getUserIdentifier()) {
                $user = $candidate;
            }
        }
        if (null === $user || null === $user->getId()) {
            throw new ToolCallException(sprintf('No account "%s".', $identifier));
        }
        $person = $this->person($xref);

        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $user->getId()]) ?? new Account()->setUserId((int) $user->getId());
        $account->setUid($person->getUid());
        $this->guard->valid($account);
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return ['account' => (int) $user->getId(), 'identifier' => $identifier, 'uid' => $person->getUid(), 'name' => $person->getFullName()];
    }

    /** @return array{uid: string, xref: string, name: string, years: string} */
    private function summary(Person $person): array
    {
        return ['uid' => $person->getUid(), 'xref' => $person->getReference(), 'name' => $person->getFullName(), 'years' => $this->genealogyExtension->years($person)];
    }

    // The transcription of a media as its document page gives it, the note written on it for a media without file
    private function transcription(Media $media): ?string
    {
        return $this->documentLibrary->transcriptionOf($media->getPath()) ?? (trim((string) $media->getNote()) ?: null);
    }

    /** @return array{kind: string, date: ?string, place: ?string, address: ?string, type: ?string, value: ?string, notes: list<string>, sources: list<array{source: string, title: ?string, page: ?string, note: ?string}>} */
    private function event(Event $event): array
    {
        return [
            'kind' => $event->getKind(),
            'date' => null !== $event->getDateRaw() ? $this->genealogyExtension->date($event, 'en') : null,
            'place' => $event->getPlace()?->getName(),
            'address' => $event->getAddress(),
            'type' => $event->getType(),
            'value' => $event->getValue(),
            'notes' => $event->getNotes(),
            'sources' => $this->citations($event->getCitations()),
        ];
    }

    // The citations with the title of their source, the page cited and the note on the citation
    /**
     * @param list<array{source: string, page: ?string, note: ?string, quality?: ?int, scan?: bool}> $citations
     *
     * @return list<array{source: string, title: ?string, page: ?string, note: ?string}>
     */
    private function citations(array $citations): array
    {
        return array_map(fn (array $citation): array => ['source' => $citation['source'], 'title' => $this->sources[$citation['source']] ?? null, 'page' => $citation['page'], 'note' => $citation['note']], $citations);
    }
}
