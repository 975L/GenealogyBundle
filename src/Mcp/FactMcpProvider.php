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
use c975L\GenealogyBundle\Gedcom\FactDetector;
use c975L\GenealogyBundle\Service\FactFinder;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// The facts on the site's MCP endpoint, for an account that writes them on the back office: listed, read, added, written and hidden, deleting left to a human
class FactMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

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
        return 'Facts are notable facts about the people of the tree, private to members and with no draft state, so a fact added or edited by an agent shows at once on the person\'s sheet, and its date on a public page showing the latest one, deleting one staying a human\'s, on the back office. A fact points to its person by their id in the genealogy software ("I0001"), found with genealogy_person_search. Each import of the tree also finds facts by itself, named by their rule (' . implode(', ', FactDetector::RULES) . '): it adds them once, never writes them again and removes them when the tree no longer bears them out; a fact not worth telling is hidden rather than deleted, so that the next import does not find it again.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('fact_list', 'Facts', 'The facts, hidden ones included, the latest dated first, 50 a page: date, person, their uid in the tree, relationship, content, the rule of the import that found it (null when written on the site) and whether it is hidden.', $this->list(...));
        yield new McpTool('fact_get', 'Fact', 'A fact: date, person, their uid in the tree, relationship, content, the rule of the import that found it and whether it is hidden.', $this->get(...));
        yield new McpTool('fact_create', 'Add a fact', 'Adds a fact, dated today unless a day is given. Facts have no draft state: it shows at once to the members.', $this->create(...), true);
        yield new McpTool('fact_edit', 'Write a fact', 'Changes only the fields given of a fact, an empty one clearing it, or hides it from the pages and the sheet; the change shows at once to the members.', $this->edit(...), true);
    }

    /** @return array{page: int, pages: int, total: int, items: list<array<string, bool|int|string|null>>} */
    public function list(int $page = 1): array
    {
        $this->guard();
        $page = max(1, $page);
        $total = $this->factFinder->count(true);

        return [
            'page' => $page,
            'pages' => (int) ceil($total / self::LIMIT),
            'total' => $total,
            'items' => array_map(self::item(...), $this->factFinder->latest(self::LIMIT, ($page - 1) * self::LIMIT, true)),
        ];
    }

    /** @return array<string, bool|int|string|null> */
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
     * @param ?string $xref         uid of the person, or their id in the genealogy software, as "I0001"
     * @param ?string $relationship how the person relates to the root of the tree
     *
     * @return array<string, bool|int|string|null>
     */
    public function create(string $person, string $content, ?string $date = null, ?string $xref = null, ?string $relationship = null): array
    {
        $this->guard();
        $fact = new Fact()
            ->setDate(self::date($date) ?? new \DateTimeImmutable('today'))
            ->setPerson(self::text($person))
            ->setContent(self::text($content))
            ->setUid($this->uid($xref, null))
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
     * @param ?string $xref         new uid of the person, or their id in the genealogy software, empty to clear it
     * @param ?string $relationship new relationship, empty to clear it
     * @param ?bool   $hidden       true to keep it out of the pages and the sheet, false to show it again
     *
     * @return array<string, bool|int|string|null>
     */
    public function edit(int $fact, ?string $date = null, ?string $person = null, ?string $content = null, ?string $xref = null, ?string $relationship = null, ?bool $hidden = null): array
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
            $found->setUid($this->uid($xref, $found->getUid()));
        }
        if (null !== $relationship) {
            $found->setRelationship(self::text($relationship));
        }
        if (null !== $hidden) {
            $found->setHidden($hidden);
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

    // The uid of a person given by uid or id, refused when nobody has it, unless it is the one the fact already holds: a person gone from the last import keeps their facts
    private function uid(?string $id, ?string $current): ?string
    {
        $id = self::text($id);
        if (null === $id || $current === $id) {
            return $id;
        }

        return $this->entityManager->getRepository(Person::class)->findOneBy([Person::isUid($id) ? 'uid' : 'xref' => $id])?->getUid() ?? throw new ToolCallException(sprintf('Nobody has the id "%s": find it with genealogy_person_search.', $id));
    }

    /** @return array<string, bool|int|string|null> */
    private static function item(Fact $fact): array
    {
        return [
            'id' => $fact->getId(),
            'date' => $fact->getDate()?->format('Y-m-d'),
            'person' => $fact->getPerson(),
            'uid' => $fact->getUid(),
            'relationship' => $fact->getRelationship(),
            'content' => $fact->getContent(),
            'rule' => $fact->getRule(),
            'hidden' => $fact->isHidden(),
        ];
    }
}
