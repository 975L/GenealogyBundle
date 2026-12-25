<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Service\GedcomStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// Takes a GEDCOM file as the tree of the site, the same way the back office does; run again on the same file, it changes nothing
#[AsCommand(
    name: 'c975l:genealogy:import',
    description: 'Imports a GEDCOM file as the tree of the site'
)]
class GedcomImportCommand extends Command
{
    public function __construct(
        private readonly GedcomStore $gedcomStore,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'GEDCOM file to import, the one kept by the last import otherwise')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Imports even a file identical to the last one')
            ->addOption('inbox', null, InputOption::VALUE_NONE, 'Imports the GEDCOM dropped in the inbox, nothing when there is none');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $file = (string) ($input->getArgument('file') ?? $this->gedcomStore->getPath());
        if (!$input->getOption('inbox') && !is_file($file)) {
            $io->error(sprintf('No GEDCOM file at "%s".', $file));

            return Command::FAILURE;
        }

        try {
            $report = $input->getOption('inbox') ? $this->gedcomStore->importDropped($force) : $this->gedcomStore->replace($file, $force);
        } catch (InvalidGedcomException | ImportBusyException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }
        if (null === $report) {
            $io->success(sprintf('No GEDCOM in "%s", nothing done.', $this->gedcomStore->getInbox()));

            return Command::SUCCESS;
        }
        if ([] !== $report->missing) {
            $io->warning(sprintf('%d media have no file in the media folder.', \count($report->missing)));
            if ($io->isVerbose()) {
                $io->listing($report->missing);
            }
        }
        if ($report->unchanged) {
            $io->success('The file has not changed since the last import, nothing done.');

            return Command::SUCCESS;
        }

        $io->success(sprintf('%d people, %d families, %d media, %d sources and %d places imported, %d removed.', $report->counts['people'], $report->counts['families'], $report->counts['media'], $report->counts['sources'] ?? 0, $report->counts['places'], $report->removed));

        return Command::SUCCESS;
    }
}
