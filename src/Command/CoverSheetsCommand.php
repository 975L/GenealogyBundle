<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Book\PersonRecords;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

// Gathers in a folder the cover sheets of the people given, of everyone holding a civil record otherwise, each named as the site hands it over, to print them in one go
#[AsCommand(
    name: 'c975l:genealogy:cover-sheets',
    description: 'Writes in a folder the cover sheets of the people given, of everyone holding a civil record otherwise'
)]
class CoverSheetsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonRecords $personRecords,
        private readonly ChartStore $chartStore,
        private readonly DocumentName $documentName,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('folder', InputArgument::REQUIRED, 'Folder the PDF are written in, created when missing')
            ->addArgument('xrefs', InputArgument::IS_ARRAY, 'Uids of the people, or their ids in the genealogy software');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tree = FamilyTree::load($this->entityManager, true);
        $xrefs = array_values(array_unique($input->getArgument('xrefs')));

        // Nothing written for a list naming someone the tree does not hold, rather than a pile missing a sheet
        $unknown = array_filter($xrefs, static fn (string $xref): bool => null === $tree->named($xref));
        if ([] !== $unknown) {
            $io->error(sprintf('Nobody has the id "%s".', implode('", "', $unknown)));

            return Command::FAILURE;
        }

        $people = [] !== $xrefs ? array_filter(array_map($tree->named(...), $xrefs)) : array_filter($tree->people(), fn (Person $person): bool => [] !== $this->personRecords->of($person, $tree)['records']);
        $folder = rtrim((string) $input->getArgument('folder'), '/');
        $filesystem = new Filesystem();
        $filesystem->mkdir($folder);
        foreach ($io->progressIterate($people) as $person) {
            $sheet = $this->chartStore->get(ChartStore::COVER_SHEET, $person->getUid()) ?? throw new \RuntimeException(sprintf('No cover sheet for "%s".', $person->getReference()));
            $filesystem->copy($sheet, $folder . '/' . $this->documentName->of(ChartStore::COVER_SHEET, $person), true);
        }
        $io->success(sprintf('%d cover sheets in "%s".', \count($people), $folder));

        return Command::SUCCESS;
    }
}
