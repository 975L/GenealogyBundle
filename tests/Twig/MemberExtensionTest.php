<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Twig;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Twig\MemberExtension;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

// Who the signed-in member is in the tree, nobody for a visitor or an account not tied
#[RequiresPhpExtension('pdo_sqlite')]
class MemberExtensionTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withTiedMember();
    }

    public function testTheTiedPersonOfTheMember(): void
    {
        $this->assertSame('I1', $this->extension(1)->me()?->getXref());
        $this->assertNull($this->extension(2)->me());
        $this->assertNull($this->extension(null)->me());
    }

    // The site's contact page offered to a member who does not find themselves
    public function testTheContactPage(): void
    {
        $this->assertSame('/contact', $this->extension(null)->contactUrl());
    }

    private function extension(?int $userId): MemberExtension
    {
        $user = null;
        if (null !== $userId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getId')->willReturn($userId);
        }
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new MemberExtension($security, new AccountRepository($registry), new PersonRepository($registry), new TestConfig(['genealogy-contact-url' => '/contact']));
    }
}
