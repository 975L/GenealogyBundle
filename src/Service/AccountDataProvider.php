<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\ConfigBundle\Account\AccountDataProviderInterface;
use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;

// The tie of a member to their sheet in the export of their data (/account/export)
class AccountDataProvider implements AccountDataProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The person the member is in the tree, nothing when they are not tied to a sheet
    public function getAccountData(UserInterface $user): array
    {
        $account = null !== $user->getId() ? $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $user->getId()]) : null;

        return $account instanceof Account ? ['genealogy' => ['person' => $account->getUid()]] : [];
    }
}
