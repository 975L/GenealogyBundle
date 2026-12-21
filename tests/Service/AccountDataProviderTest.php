<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Service\AccountDataProvider;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The tie of a member to their sheet in the export of their data, nothing for a member not tied nor for a visitor not yet stored
#[RequiresPhpExtension('pdo_sqlite')]
class AccountDataProviderTest extends TestCase
{
    public function testTheTieInTheExportedData(): void
    {
        $entityManager = TestEntityManager::withTiedMember();
        $provider = new AccountDataProvider($entityManager);

        $this->assertSame(['genealogy' => ['person' => TestEntityManager::uidOf($entityManager, 'I1')]], $provider->getAccountData($this->user(1)));
        $this->assertSame([], $provider->getAccountData($this->user(2)));
        $this->assertSame([], $provider->getAccountData($this->user(null)));
    }

    // A member by their id, none for a visitor not yet stored
    private function user(?int $id): UserInterface
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }
}
