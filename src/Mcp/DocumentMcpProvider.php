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
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use Mcp\Server\Exception\ToolCallException;

// The documents of the media folder and the saves on the site's MCP endpoint, read as a member browses them; the files themselves are only ever added on the server
class DocumentMcpProvider implements McpToolProviderInterface
{
    // Documents a list gives at most, one page of them
    public const int LIMIT = 50;

    public function __construct(
        private readonly DocumentLibrary $documentLibrary,
        private readonly MediaFiles $mediaFiles,
        private readonly McpGuard $guard,
    ) {
    }

    public function getMcpKey(): string
    {
        return 'documents';
    }

    public function getMcpInstructions(): string
    {
        return 'The documents are the files of the media folder (scans, photos, books) members browse folder by folder, whether or not the GEDCOM names them, each with its transcription: the one the genealogy software holds (the note of the media, or of a citation carrying it as its scan), else the one written beside it in a text file of the same name; the saves are the exports of the genealogy software members download. Both are read only here: a file is added or replaced on the server.';
    }

    public function getMcpTools(): iterable
    {
        yield new McpTool('genealogy_document_list', 'Documents', 'Without folder nor query, the folders and how many documents each holds itself, a folder named by its path in the media folder ("Export/Records"), "-" the media folder itself; with a folder, its documents, 50 a page in name order; with a query, the documents whose name or transcription holds it, in that folder and those under it or in all. Each document: folder, name, path in the media folder, size in bytes and whether it has a transcription.', $this->list(...));
        yield new McpTool('genealogy_document_get', 'Document', 'A document of a folder: path in the media folder, size in bytes and its transcription.', $this->get(...));
        yield new McpTool('genealogy_export_list', 'Saves', 'The saves and exports offered to the members: name, size in bytes and day of the file.', $this->exports(...));
    }

    // The folders, the documents of one or those a query finds
    /**
     * @param ?string $folder folder of the media folder by its path, as listed
     * @param ?string $query  part of a file name
     *
     * @return array<string, mixed>
     */
    public function list(?string $folder = null, ?string $query = null, int $page = 1): array
    {
        $this->guard();
        if (null === $folder && null === $query) {
            return ['folders' => array_map(fn (string $name): array => ['folder' => $name, 'documents' => \count($this->documentLibrary->files($name))], $this->documentLibrary->folders())];
        }
        if (null !== $folder && null === $this->documentLibrary->folder($folder)) {
            throw new ToolCallException(\sprintf('No folder "%s".', $folder));
        }

        $found = null !== $query && '' !== trim($query)
            ? $this->documentLibrary->search($query, $folder)
            : array_map(fn (\SplFileInfo $file): array => ['folder' => (string) $this->documentLibrary->folder((string) $folder), 'file' => $file], $this->documentLibrary->files((string) $folder));
        $page = max(1, $page);

        return [
            'page' => $page,
            'pages' => (int) ceil(\count($found) / self::LIMIT),
            'total' => \count($found),
            'items' => array_map(fn (array $item): array => $this->item($item['folder'], $item['file']), \array_slice($found, ($page - 1) * self::LIMIT, self::LIMIT)),
        ];
    }

    /** @return array<string, int|string|bool|null> */
    public function get(string $folder, string $name): array
    {
        $this->guard();
        $file = $this->documentLibrary->file($folder, $name);
        if (null === $file) {
            throw new ToolCallException(\sprintf('No document "%s" in the folder "%s".', $name, $folder));
        }
        $folder = (string) $this->documentLibrary->folder($folder);

        return [...$this->item($folder, $file), 'transcription' => $this->documentLibrary->transcription($folder, $name)];
    }

    /** @return list<array{name: string, size: int, date: string}> */
    public function exports(): array
    {
        $this->guard();

        return array_map(static fn (\SplFileInfo $file): array => ['name' => $file->getFilename(), 'size' => (int) $file->getSize(), 'date' => date('Y-m-d', (int) $file->getMTime())], $this->mediaFiles->exports());
    }

    /** @return array{folder: string, name: string, path: string, size: int, transcribed: bool} */
    private function item(string $folder, \SplFileInfo $file): array
    {
        return [
            'folder' => $folder,
            'name' => $file->getFilename(),
            'path' => DocumentLibrary::path($folder, $file->getFilename()),
            'size' => (int) $file->getSize(),
            'transcribed' => null !== $this->documentLibrary->transcription($folder, $file->getFilename()),
        ];
    }

    // The documents are the members', read by an account that writes the tree's pages
    private function guard(): void
    {
        $this->guard->role('site-role-editor', 'This account may not read the documents.');
    }
}
