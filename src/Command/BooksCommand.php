<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Command;

use c975L\ConfigBundle\Service\SiteLocales;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\PersonChart;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\GedcomStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Translation\LocaleSwitcher;

// Draws ahead, in one language of the site, every PDF of every person of the tree, the bundle's and those the application adds (PersonChartProviderInterface), the members' own first: a chart is otherwise drawn when first opened, so it is run by hand, never by the preparation; run again, it only draws what the tree changed, and a run overtaken by a newer import, or by a GEDCOM dropped in the inbox, stops for the next one
#[AsCommand(
    name: 'c975l:genealogy:books',
    description: 'Draws every PDF of every person of the tree in one language, the members\' people first'
)]
class BooksCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GedcomStore $gedcomStore,
        private readonly ChartStore $chartStore,
        private readonly SiteLocales $siteLocales,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
        parent::__construct();
    }

    // The language drawn in, that of the command by default
    protected function configure(): void
    {
        $this->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Language of the site to draw in, e.g. "fr"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $locale = (string) ($input->getOption('locale') ?? $this->localeSwitcher->getLocale());
        if (!\in_array($locale, $this->siteLocales->all(), true)) {
            $io->error(\sprintf('"%s" is no language of the site (%s).', $locale, implode(', ', $this->siteLocales->all())));

            return Command::INVALID;
        }
        $uids = $this->uids();
        $import = $this->lastImport();

        // A chart that fails is told and left to the next run, the others drawn all the same
        $kinds = [...ChartStore::KINDS, ...array_map(static fn (PersonChart $chart): string => $chart->kind, $this->chartStore->added())];
        $failed = [];
        $done = 0;
        foreach ($io->progressIterate($uids) as $uid) {
            // A newer import, or a GEDCOM dropped that the scheduler imports only once this run ends, overtakes it: the next one draws its tree, keeping what it leaves unchanged
            if ($import !== $this->lastImport() || null !== $this->gedcomStore->getDropped()) {
                $io->note('A newer tree arrived, the remaining people are left to the next run.');

                break;
            }
            ++$done;
            try {
                $this->localeSwitcher->runWithLocale($locale, fn () => $this->draw($uid, $kinds));
            } catch (\Throwable $exception) {
                $failed[] = $uid . ': ' . $exception->getMessage();
            }
        }

        if ([] !== $failed) {
            $io->warning($failed);
        }
        $io->success(\sprintf('%d people ready in "%s".', $done - \count($failed), $locale));

        return Command::SUCCESS;
    }

    // Draws every PDF of a person in the language being run, each kept until the next import
    /** @param list<string> $kinds */
    private function draw(string $uid, array $kinds): void
    {
        foreach ($kinds as $kind) {
            $this->chartStore->get($kind, $uid);
        }
    }

    // The id of the last import, null before the first one
    private function lastImport(): ?int
    {
        $id = $this->entityManager->createQueryBuilder()->select('MAX(i.id)')->from(ImportLog::class, 'i')->getQuery()->getSingleScalarResult();

        return null === $id ? null : (int) $id;
    }

    // The people the accounts are tied to, then everyone else of the tree, each once
    /** @return list<string> */
    private function uids(): array
    {
        $tied = array_map(static fn (Account $account): string => (string) $account->getUid(), $this->entityManager->getRepository(Account::class)->findAll());
        $all = array_merge($tied, array_map(strval(...), $this->entityManager->createQueryBuilder()->select('p.uid')->from(Person::class, 'p')->orderBy('p.xref')->getQuery()->getSingleColumnResult()));

        return array_values(array_unique(array_filter($all, static fn (string $uid): bool => '' !== $uid)));
    }
}
