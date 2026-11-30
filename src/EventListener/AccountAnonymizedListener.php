<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\EventListener;

use c975L\ConfigBundle\Event\UserAnonymizedEvent;
use c975L\GenealogyBundle\Repository\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

// An account anonymized or deleted is no longer anyone of the tree: the tie is erased with it, no foreign key doing it
#[AsEventListener]
class AccountAnonymizedListener
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The event is dispatched before the flush of the anonymization, which then writes this removal with it
    public function __invoke(UserAnonymizedEvent $event): void
    {
        $userId = $event->user->getId();
        if (null === $userId) {
            return;
        }

        $account = $this->accountRepository->findOneBy(['userId' => (int) $userId]);
        if (null !== $account) {
            $this->entityManager->remove($account);
        }
    }
}
