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
use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\Service\NewsFinder;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// The news on the site's MCP endpoint, for an account that writes them on the back office: listed, read, added and written, deleting left to a human
class NewsMcpProvider implements McpToolProviderInterface
{
    use McpInputTrait;

    // News a list gives at most, one page of them
    public const int LIMIT = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NewsFinder $newsFinder,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'news';
    }

    public function getMcpInstructions(): string
    {
        return 'News are dated lines of what was added to the genealogy, with no draft state, so a news added or edited by an agent shows at once wherever the site lists them, deleting one staying a human\'s, on the back office. An import writes none: what it brought is the history of the tree (genealogy_history_days), the history page of the site showing the news among it.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('news_list', 'News', 'The news, the latest dated first, 50 a page: date, content and link of each.', $this->list(...));
        yield new McpTool('news_get', 'News item', 'A news: date, content and link.', $this->get(...));
        yield new McpTool('news_create', 'Add a news', 'Adds a news, dated today unless a day is given. News have no draft state: it shows at once on the site.', $this->create(...), true);
        yield new McpTool('news_edit', 'Write a news', 'Changes only the fields given of a news, an empty link clearing it; the change shows at once on the site.', $this->edit(...), true);
    }

    /** @return array{page: int, pages: int, total: int, items: list<array<string, int|string|null>>} */
    public function list(int $page = 1): array
    {
        $this->guard();
        $page = max(1, $page);
        $total = $this->newsFinder->count();

        return [
            'page' => $page,
            'pages' => (int) ceil($total / self::LIMIT),
            'total' => $total,
            'items' => array_map(self::item(...), $this->newsFinder->latest(self::LIMIT, ($page - 1) * self::LIMIT)),
        ];
    }

    /** @return array<string, int|string|null> */
    public function get(int $news): array
    {
        $this->guard();

        return self::item($this->found($news));
    }

    // A news added as its screen adds one, refused as the screen's form would refuse it
    /**
     * @param string  $content what was added
     * @param ?string $date    day of the news, as "2026-01-31", today when none
     * @param ?string $url     where it is seen: a path of the site or a http(s) address
     *
     * @return array<string, int|string|null>
     */
    public function create(string $content, ?string $date = null, ?string $url = null): array
    {
        $this->guard();
        $news = new NewsItem()
            ->setDate(self::date($date) ?? new \DateTimeImmutable('today'))
            ->setContent(self::text($content))
            ->setUrl(self::text($url));
        $this->save($news, false);

        return self::item($news);
    }

    // A news' fields changed, only those given, an empty link clearing it
    /**
     * @param int     $news    id of the news
     * @param ?string $date    new day, as "2026-01-31"
     * @param ?string $content new text
     * @param ?string $url     new link, empty to clear it
     *
     * @return array<string, int|string|null>
     */
    public function edit(int $news, ?string $date = null, ?string $content = null, ?string $url = null): array
    {
        $this->guard();
        $found = $this->found($news);
        if (null !== $date) {
            $found->setDate(self::date($date));
        }
        if (null !== $content) {
            $found->setContent(self::text($content));
        }
        if (null !== $url) {
            $found->setUrl(self::text($url));
        }
        $this->save($found, true);

        return self::item($found);
    }

    // The role of the news' screen
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not work on the news.');
    }

    private function found(int $id): NewsItem
    {
        return $this->entityManager->find(NewsItem::class, $id) ?? throw new ToolCallException(sprintf('No news %d.', $id));
    }

    /** @return array<string, int|string|null> */
    private static function item(NewsItem $news): array
    {
        return [
            'id' => $news->getId(),
            'date' => $news->getDate()?->format('Y-m-d'),
            'content' => $news->getContent(),
            'url' => $news->getUrl(),
        ];
    }
}
