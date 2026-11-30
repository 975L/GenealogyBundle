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
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// The tree on the site's MCP endpoint, read as a member reads it, and the ties between accounts and sheets written as an administrator does on the back office; the tree itself is only ever written by an import of the genealogy software's GEDCOM
class GenealogyMcpProvider implements McpToolProviderInterface
{
    // Media a list gives at most, one page of them
    public const int MEDIA_LIMIT = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonSearch $personSearch,
        private readonly SurnameIndex $surnameIndex,
        private readonly PlaceDirectory $placeDirectory,
        private readonly GenealogyExtension $genealogyExtension,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'genealogy';
    }

    public function getMcpInstructions(): string
    {
        return 'The tree is a read-only copy of the GEDCOM the genealogy software exports: an agent reads its people by their id in that software ("I0001"), a correction going into the software then a new import from the back office. An account of the site is tied to the person it is in the tree by the member on « Who are you? » or by an administrator, which an agent may also do, the member then finding their own family on the site. The media (scans, photos) are listed with their transcription, the note written on them in the genealogy software, and the people they are attached to.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_person_search', 'Find people', 'The people whose names or id hold every word given, whatever the accents or case, 100 at most: id, name and life span of each.', $this->search(...));
        yield new McpTool('genealogy_person_get', 'Person', 'A person by their id: name, sex, life span, events with their dates, places and addresses, parents, unions with their children, notes, and media with their transcription.', $this->get(...));
        yield new McpTool('genealogy_surname_list', 'Surnames', 'Every surname of the tree with how many people bear it, in alphabetical order.', $this->surnames(...));
        yield new McpTool('genealogy_place_list', 'Places', 'Every place of the tree with its coordinates when known and how many events happened there.', $this->places(...));
        yield new McpTool('genealogy_media_list', 'Media', 'The media of the tree (scans, photos), 50 a page in the order of their path: id in the tree, path, title, transcription and the people each is attached to, those of a family being its couple; only the media with no transcription yet when asked.', $this->media(...));
        yield new McpTool('genealogy_import_status', 'Last import', 'When the tree was last imported and what it holds: people, families, media and places.', $this->importStatus(...));
        yield new McpTool('genealogy_account_list', 'Accounts and sheets', 'The accounts tied to a person of the tree: account id, its identifier, the person\'s id and name.', $this->accounts(...));
        yield new McpTool('genealogy_account_set', 'Tie an account', 'Ties an account, given by its identifier, to the person of the tree given by their id, replacing the person it was tied to.', $this->setAccount(...), true);
    }

    /** @return list<array{xref: string, name: string, years: string}> */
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
        $person = $tree->get($xref) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));

        return [
            ...$this->summary($person),
            'sex' => $person->getSex()->value,
            'events' => array_map($this->event(...), $person->getEvents()->toArray()),
            'parents' => array_map($this->summary(...), array_values(array_filter([$person->getFather(), $person->getMother()]))),
            'unions' => array_map(fn (array $union): array => [
                'spouse' => null !== $union['spouse'] ? $this->summary($union['spouse']) : null,
                'events' => array_map($this->event(...), $union['family']->getEvents()->toArray()),
                'children' => array_map($this->summary(...), array_values($union['family']->getChildren()->toArray())),
            ], $tree->unions($person)),
            'notes' => $person->getNotes(),
            'media' => array_map(static fn ($media): array => ['path' => $media->getPath(), 'title' => $media->getTitle(), 'transcription' => $media->getNote()], $person->getMedia()->toArray()),
        ];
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

    // The media of the tree, one page of them, with the people each is attached to
    /**
     * @param int  $page          page of 50 media, from 1
     * @param bool $untranscribed only the media whose transcription is still to write in the genealogy software
     *
     * @return array{page: int, pages: int, total: int, items: list<array<string, mixed>>}
     */
    public function media(int $page = 1, bool $untranscribed = false): array
    {
        $this->guard->role('site-role-editor', 'This account may not read the tree.');
        $page = max(1, $page);
        $query = $this->entityManager->createQueryBuilder()->select('m')->from(Media::class, 'm');
        if ($untranscribed) {
            $query->andWhere("m.note IS NULL OR m.note = ''");
        }
        $total = (int) (clone $query)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();

        /** @var list<Media> $media */
        $media = $query->orderBy('m.path')->addOrderBy('m.id')->setFirstResult(($page - 1) * self::MEDIA_LIMIT)->setMaxResults(self::MEDIA_LIMIT)->getQuery()->getResult();
        $people = $this->peopleOf($media);

        return [
            'page' => $page,
            'pages' => (int) ceil($total / self::MEDIA_LIMIT),
            'total' => $total,
            'items' => array_map(fn (Media $item): array => [
                'xref' => $item->getXref(),
                'path' => $item->getPath(),
                'title' => $item->getTitle(),
                'transcription' => $item->getNote(),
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

    /** @return list<array{account: ?int, identifier: ?string, xref: ?string, name: ?string}> */
    public function accounts(): array
    {
        $this->guard->role('site-role-admin', 'This account may not manage the accounts.');
        $identifiers = [];
        foreach ($this->entityManager->getRepository(UserInterface::class)->findAll() as $user) {
            $identifiers[(int) $user->getId()] = $user->getUserIdentifier();
        }

        return array_map(fn (Account $account): array => [
            'account' => $account->getUserId(),
            'identifier' => $identifiers[(int) $account->getUserId()] ?? null,
            'xref' => $account->getXref(),
            'name' => null !== $account->getXref() ? $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $account->getXref()])?->getFullName() : null,
        ], $this->entityManager->getRepository(Account::class)->findBy([], ['id' => \SortDirection::Ascending]));
    }

    /** @return array{account: int, identifier: string, xref: string, name: string} */
    public function setAccount(string $identifier, string $xref): array
    {
        $this->guard->role('site-role-admin', 'This account may not manage the accounts.');
        $user = null;
        foreach ($this->entityManager->getRepository(UserInterface::class)->findAll() as $candidate) {
            if ($identifier === $candidate->getUserIdentifier()) {
                $user = $candidate;
            }
        }
        if (null === $user || null === $user->getId()) {
            throw new ToolCallException(sprintf('No account "%s".', $identifier));
        }
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw new ToolCallException(sprintf('Nobody has the id "%s".', $xref));

        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $user->getId()]) ?? new Account()->setUserId((int) $user->getId());
        $account->setXref($xref);
        $this->guard->valid($account);
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return ['account' => (int) $user->getId(), 'identifier' => $identifier, 'xref' => $xref, 'name' => $person->getFullName()];
    }

    // The people each media is attached to, by the media's id, read in two queries for the whole page: those it is attached to, then the couples of the families it is attached to
    /**
     * @param list<Media> $media
     *
     * @return array<int, list<Person>>
     */
    private function peopleOf(array $media): array
    {
        if ([] === $media) {
            return [];
        }

        $people = [];
        foreach ($this->entityManager->createQuery('SELECT p, m.id AS media FROM ' . Person::class . ' p JOIN p.media m WHERE m IN (:media) ORDER BY p.xref')->setParameter('media', $media)->getResult() as $row) {
            $people[(int) $row['media']][] = $row[0];
        }
        foreach ($this->entityManager->createQuery('SELECT f, h, w, m.id AS media FROM ' . Family::class . ' f JOIN f.media m LEFT JOIN f.husband h LEFT JOIN f.wife w WHERE m IN (:media) ORDER BY f.xref')->setParameter('media', $media)->getResult() as $row) {
            foreach (array_filter([$row[0]->getHusband(), $row[0]->getWife()]) as $spouse) {
                $people[(int) $row['media']][] = $spouse;
            }
        }

        return $people;
    }

    /** @return array{xref: string, name: string, years: string} */
    private function summary(Person $person): array
    {
        return ['xref' => $person->getXref(), 'name' => $person->getFullName(), 'years' => $this->genealogyExtension->years($person)];
    }

    /** @return array{kind: string, date: ?string, place: ?string, address: ?string, value: ?string} */
    private function event(Event $event): array
    {
        return [
            'kind' => $event->getKind(),
            'date' => null !== $event->getDateRaw() ? $this->genealogyExtension->date($event, 'en') : null,
            'place' => $event->getPlace()?->getName(),
            'address' => $event->getAddress(),
            'value' => $event->getValue(),
        ];
    }
}
