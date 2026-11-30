<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;

// The printed books, each named after the fingerprint of its HTML: drawn the first time it is asked for, served as it is afterwards, drawn again only once the tree or the layout changes what it shows
class BookStore
{
    // Raised whenever the way the HTML becomes a PDF changes without the HTML changing
    private const int VERSION = 1;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookBuilder $bookBuilder,
        private readonly PdfGeneratorInterface $pdfGenerator,
        private readonly LockFactory $lockFactory,
        #[Autowire('%kernel.project_dir%/var/genealogy/books')]
        private readonly string $folder,
        #[Autowire('%kernel.project_dir%/var/genealogy/thumbnails')]
        private readonly string $thumbnailFolder,
    ) {
    }

    // The path of the book of a person, drawn when its fingerprint has none yet, null when nobody has this xref
    public function get(string $xref): ?string
    {
        $html = $this->bookBuilder->html($xref, FamilyTree::load($this->entityManager));
        if (null === $html) {
            return null;
        }

        $book = $this->folder . '/' . $xref . '-' . substr(hash('sha256', $html . '|' . self::VERSION), 0, 16) . '.pdf';
        if (is_file($book)) {
            return $book;
        }

        // One drawing per person at a time: a second member asking meanwhile waits for it rather than drawing it again
        $lock = $this->lockFactory->createLock('c975l-genealogy-book-' . $xref, 300);
        $lock->acquire(true);
        try {
            if (!is_file($book)) {
                $this->draw($html, $book, $xref);
            }
        } finally {
            $lock->release();
        }

        return $book;
    }

    // The PDF written aside then moved in place, so that a reader never meets half a file, and the earlier books of the person removed
    private function draw(string $html, string $book, string $xref): void
    {
        $pdf = $this->pdfGenerator->renderHtml($html, ['paper' => 'A4', 'basePath' => $this->thumbnailFolder . '/']);

        $filesystem = new Filesystem();
        $filesystem->mkdir($this->folder);
        foreach (glob($this->folder . '/' . $xref . '-*.pdf') ?: [] as $earlier) {
            $filesystem->remove($earlier);
        }
        $temporary = $filesystem->tempnam($this->folder, 'book-', '.tmp');
        $filesystem->dumpFile($temporary, $pdf);
        $filesystem->rename($temporary, $book, true);
    }
}
