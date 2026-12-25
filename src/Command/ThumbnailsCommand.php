<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// Draws ahead the thumbnails the pages would otherwise draw on their first visit, those of the media of the tree and of the documents of the media folder, and removes those neither leads to any more; run again, it only draws what changed
#[AsCommand(
    name: 'c975l:genealogy:thumbnails',
    description: 'Draws the missing thumbnails of the media and documents and removes the unused ones'
)]
class ThumbnailsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ThumbnailStore $thumbnailStore,
        private readonly DocumentLibrary $documentLibrary,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $paths = array_map(static fn (Media $media): string => $media->getPath(), $this->entityManager->getRepository(Media::class)->findAll());
        foreach ($this->documentLibrary->folders() as $folder) {
            foreach ($this->documentLibrary->files($folder) as $file) {
                $paths[] = DocumentLibrary::path($folder, $file->getFilename());
            }
        }
        $paths = array_values(array_unique($paths));

        $drawn = 0;
        foreach ($io->progressIterate($paths) as $path) {
            if (ThumbnailStore::canDraw($path) && null !== $this->thumbnailStore->get($path)) {
                ++$drawn;
            }
        }
        $removed = $this->thumbnailStore->prune($paths);

        $io->success(sprintf('%d thumbnails ready, %d unused removed.', $drawn, $removed));

        return Command::SUCCESS;
    }
}
