<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\GenealogyBundle\Book\BookStore;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\GedcomStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// Draws ahead the book and the previews of every person of the tree, the members' own first, since a member explores the sheets of the others too: each sheet shows them and opens the book at once after an import; run again, it only draws what the tree changed, and a run overtaken by a newer import, or by a GEDCOM dropped in the inbox, stops for the next one
#[AsCommand(
    name: 'c975l:genealogy:books',
    description: 'Draws the books and the previews of every person of the tree whose tree changed, the members\' people first'
)]
class BooksCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BookStore $bookStore,
        private readonly PreviewStore $previewStore,
        private readonly GedcomStore $gedcomStore,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $xrefs = $this->xrefs();
        $import = $this->lastImport();

        // A book or a preview that fails is told and left to the next run, the others drawn all the same; its failure forgotten, the member never shown a book they did not ask for as failed
        $failed = [];
        $done = 0;
        foreach ($io->progressIterate($xrefs) as $xref) {
            // A newer import, or a GEDCOM dropped that the scheduler imports only once this run ends, overtakes it: the next one draws its tree, keeping the books it leaves unchanged
            if ($import !== $this->lastImport() || null !== $this->gedcomStore->getDropped()) {
                $io->note('A newer tree arrived, the remaining books are left to the next run.');

                break;
            }
            ++$done;
            try {
                $this->bookStore->get($xref);
                foreach (PreviewStore::KINDS as $kind) {
                    $this->previewStore->get($kind, $xref);
                }
            } catch (\Throwable $exception) {
                $this->bookStore->forget($xref);
                $failed[] = $xref . ': ' . $exception->getMessage();
            }
        }

        if ([] !== $failed) {
            $io->warning($failed);
        }
        $io->success(sprintf('%d books ready.', $done - \count($failed)));

        return Command::SUCCESS;
    }

    // The id of the last import, null before the first one
    private function lastImport(): ?int
    {
        $id = $this->entityManager->createQueryBuilder()->select('MAX(i.id)')->from(ImportLog::class, 'i')->getQuery()->getSingleScalarResult();

        return null === $id ? null : (int) $id;
    }

    // The people the accounts are tied to, then everyone else of the tree, each once
    /** @return list<string> */
    private function xrefs(): array
    {
        $tied = array_map(static fn (Account $account): string => (string) $account->getXref(), $this->entityManager->getRepository(Account::class)->findAll());
        $all = array_merge($tied, array_map(strval(...), $this->entityManager->createQueryBuilder()->select('p.xref')->from(Person::class, 'p')->orderBy('p.xref')->getQuery()->getSingleColumnResult()));

        return array_values(array_unique(array_filter($all, static fn (string $xref): bool => '' !== $xref)));
    }
}
