<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PreviewStore;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Gedcom\ImportBusyException;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Gedcom\UidBackfill;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\PreparationRequest;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

// Imports the GEDCOM dropped in the inbox, then prepares what the members would otherwise wait for once a tree is imported, whichever way it came, or once a whole preparation is asked for (PreparationRequest): the thumbnails, then the charts; run on a cadence, it does nothing until the next drop, import or request
#[AsCommand(
    name: 'c975l:genealogy:prepare',
    description: 'Imports the GEDCOM dropped in the inbox, then draws the thumbnails and the books once a tree is imported'
)]
class PrepareCommand extends Command
{
    // The import last prepared for, kept in the cache: a cleared cache only costs one more pass, which draws nothing new
    private const string CACHE_KEY = 'c975l_genealogy_prepared_import';

    public function __construct(
        private readonly GedcomStore $gedcomStore,
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
        private readonly PreparationRequest $preparationRequest,
        private readonly TreeCacheInvalidator $treeCacheInvalidator,
        private readonly ChartStore $chartStore,
        private readonly PreviewStore $previewStore,
        private readonly UidBackfill $uidBackfill,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Prepares even without a new import, catching up what a run may have missed');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // A tree stored before uids gets them without waiting for the next import
        if ($this->uidBackfill->run()) {
            $this->treeCacheInvalidator->invalidate();
        }
        $dropped = $this->importDropped($io);
        $import = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending])?->getId();
        $prepared = $this->cache->get(self::CACHE_KEY, static fn (ItemInterface $item): int => 0);
        $whole = $input->getOption('all') || $this->preparationRequest->isAsked();
        if (null === $import || (!$dropped && !$whole && $prepared === $import)) {
            $io->success('Nothing dropped nor imported since the last preparation, nothing done.');

            return Command::SUCCESS;
        }

        // A first preparation outlasts the cadence it runs on: the next run leaves it to finish rather than draw the same files beside it
        $lock = $this->preparationRequest->lock();
        if (!$lock->acquire()) {
            $io->success('A preparation is already running, nothing done.');

            return Command::SUCCESS;
        }

        // A whole preparation asked for (genealogy_prepare) is taken now, one asked from here on left to the next run
        $this->preparationRequest->take();
        try {
            // A whole preparation, asked after an update of the bundle, first forgets what the pages and books kept of the tree, a cache outliving a deployment
            if ($whole) {
                $this->treeCacheInvalidator->invalidate();
            }

            // The charts drawn before the last import and the previews named before the languages are never served again
            $this->chartStore->purge();
            $this->previewStore->purge();
            foreach (['c975l:genealogy:thumbnails', 'c975l:genealogy:books'] as $name) {
                $command = $this->getApplication()?->find($name) ?? throw new \LogicException(\sprintf('No command "%s".', $name));
                if (Command::SUCCESS !== $command->run(new ArrayInput([]), $output)) {
                    return Command::FAILURE;
                }
            }
            $this->cache->delete(self::CACHE_KEY);
            $this->cache->get(self::CACHE_KEY, static fn (ItemInterface $item): int => $import);

            // A successful pass removes what a drawing stopped midway left aside, so that no step lingers nor is copied with the drawings
            $this->chartStore->sweep();
            $this->previewStore->sweep();
        } finally {
            $lock->release();
        }

        return Command::SUCCESS;
    }

    // Imports the inbox, true when it held a file: media sent with an unchanged GEDCOM still need their thumbnails; a refused or busy import is told and the preparation goes on
    private function importDropped(SymfonyStyle $io): bool
    {
        try {
            return null !== $this->gedcomStore->importDropped();
        } catch (InvalidGedcomException | ImportBusyException $exception) {
            $io->warning($exception->getMessage());

            return false;
        }
    }
}
