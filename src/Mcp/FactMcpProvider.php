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
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\FactFinder;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// The facts on the site's MCP endpoint, for an account that writes them on the back office: listed, read, added and written, deleting left to a human
class FactMcpProvider implements McpToolProviderInterface
{
    // Facts a list gives at most, one page of them
    public const int LIMIT = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FactFinder $factFinder,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'fact';
    }

    public function getMcpInstructions(): string
    {
        return 'Facts are notable facts about the people of the tree, private to members and with no draft state, so a fact added or edited by an agent shows at once on the person\'s sheet and their descendants\' "My family", and its date on a public page showing the latest one, deleting one staying a human\'s, on the back office. A fact points to its person by their id in the genealogy software ("I0001"), found with genealogy_person_search.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('fact_list', 'Facts', 'The facts, the latest dated first, 50 a page: date, person, their id in the tree, relationship and content of each.', $this->list(...));
        yield new McpTool('fact_get', 'Fact', 'A fact: date, person, their id in the tree, relationship and content.', $this->get(...));
        yield new McpTool('fact_create', 'Add a fact', 'Adds a fact, dated today unless a day is given. Facts have no draft state: it shows at once to the members.', $this->create(...), true);
        yield new McpTool('fact_edit', 'Write a fact', 'Changes only the fields given of a fact, an empty one clearing it; the change shows at once to the members.', $this->edit(...), true);
    }

    /** @return array{page: int, pages: int, total: int, items: list<array<string, int|string|null>>} */
    public function list(int $page = 1): array
    {
        $this->guard();
        $page = max(1, $page);
        $total = $this->factFinder->count();

        return [
            'page' => $page,
            'pages' => (int) ceil($total / self::LIMIT),
            'total' => $total,
            'items' => array_map(self::item(...), $this->factFinder->latest(self::LIMIT, ($page - 1) * self::LIMIT)),
        ];
    }

    /** @return array<string, int|string|null> */
    public function get(int $fact): array
    {
        $this->guard();

        return self::item($this->found($fact));
    }

    // A fact added as its screen adds one, refused as the screen's form would refuse it
    /**
     * @param string  $person       person or persons the fact is about, as they are to be shown
     * @param string  $content      the fact or story
     * @param ?string $date         day the fact is added on the site, as "2026-01-31", today when none
     * @param ?string $xref         id of the person in the genealogy software, as "I0001"
     * @param ?string $relationship how the person relates to the root of the tree
     *
     * @return array<string, int|string|null>
     */
    public function create(string $person, string $content, ?string $date = null, ?string $xref = null, ?string $relationship = null): array
    {
        $this->guard();
        $fact = new Fact()
            ->setDate(self::date($date) ?? new \DateTimeImmutable('today'))
            ->setPerson(self::text($person))
            ->setContent(self::text($content))
            ->setXref($this->xref($xref, null))
            ->setRelationship(self::text($relationship));
        $this->save($fact, false);

        return self::item($fact);
    }

    // A fact's fields changed, only those given, an empty one clearing it
    /**
     * @param int     $fact         id of the fact
     * @param ?string $date         new day, as "2026-01-31"
     * @param ?string $person       new person or persons
     * @param ?string $content      new fact or story
     * @param ?string $xref         new id in the genealogy software, empty to clear it
     * @param ?string $relationship new relationship, empty to clear it
     *
     * @return array<string, int|string|null>
     */
    public function edit(int $fact, ?string $date = null, ?string $person = null, ?string $content = null, ?string $xref = null, ?string $relationship = null): array
    {
        $this->guard();
        $found = $this->found($fact);
        if (null !== $date) {
            $found->setDate(self::date($date));
        }
        if (null !== $person) {
            $found->setPerson(self::text($person));
        }
        if (null !== $content) {
            $found->setContent(self::text($content));
        }
        if (null !== $xref) {
            $found->setXref($this->xref($xref, $found->getXref()));
        }
        if (null !== $relationship) {
            $found->setRelationship(self::text($relationship));
        }
        $this->save($found, true);

        return self::item($found);
    }

    // The role of the facts' screen
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not work on the facts.');
    }

    private function found(int $id): Fact
    {
        return $this->entityManager->find(Fact::class, $id) ?? throw new ToolCallException(sprintf('No fact %d.', $id));
    }

    // Checked by the constraints of the entity as the screen's form runs them, then written, a refused change taken back off a fact already stored
    private function save(Fact $fact, bool $managed): void
    {
        try {
            $this->guard->valid($fact);
        } catch (ToolCallException $exception) {
            if ($managed) {
                $this->entityManager->refresh($fact);
            }

            throw $exception;
        }
        $this->entityManager->persist($fact);
        $this->entityManager->flush();
    }

    // A "Y-m-d" day, null for an empty one, refused when it is no real day
    private static function date(?string $date): ?\DateTimeImmutable
    {
        $date = trim((string) $date);
        if ('' === $date) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false === $day || $day->format('Y-m-d') !== $date) {
            throw new ToolCallException(sprintf('The date "%s" is no day written as "2026-01-31".', $date));
        }

        return $day;
    }

    // An id of the tree, refused when nobody has it, unless it is the one the fact already holds: a person gone from the last import keeps their facts
    private function xref(?string $xref, ?string $current): ?string
    {
        $xref = self::text($xref);
        if (null === $xref || $current === $xref || null !== $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref])) {
            return $xref;
        }

        throw new ToolCallException(sprintf('Nobody has the id "%s": find it with genealogy_person_search.', $xref));
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return '' === $text ? null : $text;
    }

    /** @return array<string, int|string|null> */
    private static function item(Fact $fact): array
    {
        return [
            'id' => $fact->getId(),
            'date' => $fact->getDate()?->format('Y-m-d'),
            'person' => $fact->getPerson(),
            'xref' => $fact->getXref(),
            'relationship' => $fact->getRelationship(),
            'content' => $fact->getContent(),
        ];
    }
}
