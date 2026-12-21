<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\EventListener;

use c975L\ConfigBundle\Contract\InactivityAwareInterface;
use c975L\ConfigBundle\Event\UserAnonymizedEvent;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\EventListener\AccountAnonymizedListener;
use c975L\GenealogyBundle\Repository\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class AccountAnonymizedListenerTest extends TestCase
{
    // The tie of an anonymized account is removed, with the flush of the anonymization itself
    public function testTheTieGoesWithTheAccount(): void
    {
        $account = new Account()->setUserId(7)->setUid('0193f2c1-0000-7000-8000-000000000001');
        $accountRepository = $this->createStub(AccountRepository::class);
        $accountRepository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Account => 7 === $criteria['userId'] ? $account : null);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('remove')->with($account);
        $entityManager->expects($this->never())->method('flush');

        $user = $this->createStub(InactivityAwareInterface::class);
        $user->method('getId')->willReturn(7);
        new AccountAnonymizedListener($accountRepository, $entityManager)(new UserAnonymizedEvent($user));
    }
}
