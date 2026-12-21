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
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\PersonInvitationTarget;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

// A relative invited from their sheet, whose account is tied to it once they enter
#[RequiresPhpExtension('pdo_sqlite')]
class PersonInvitationTargetTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withTiedMember();
    }

    public function testTheSubjectNamesThePersonAndTheirId(): void
    {
        $person = TestEntityManager::person($this->entityManager, 'I1')->setLifeSpan(1990, null, false);

        $this->assertSame($person->getFullName() . ' (I1)', $this->target()->getInvitationSubject('I1'));
        $this->assertNull($this->target()->getInvitationSubject('I999'));

        $person->setLifeSpan(1990, 2020, true);
        $this->assertNull($this->target()->getInvitationSubject('I1'));
    }

    #[DataProvider('lives')]
    public function testWhoMayBeInvited(bool $expected, ?int $birthYear, bool $deceased): void
    {
        $this->assertSame($expected, $this->target()->isInvitable(new Person('I100')->setLifeSpan($birthYear, null, $deceased)));
    }

    /** @return iterable<string, array{bool, ?int, bool}> */
    public static function lives(): iterable
    {
        yield 'living' => [true, 1990, false];
        yield 'no birth known' => [true, null, false];
        yield 'oldest age' => [true, 1916, false];
        yield 'death merely missing' => [false, 1915, false];
        yield 'deceased without a date' => [false, 1990, true];
    }

    public function testTheAccountIsTiedAndLandsOnTheSheet(): void
    {
        $this->assertSame('/genealogy_person/' . $this->uid('I2'), $this->target()->acceptInvitation($this->uid('I2'), $this->user(2)));
        $this->entityManager->flush();

        $this->assertSame($this->uid('I2'), $this->account(2)?->getUid());
    }

    // The one account of a member moves to the sheet the administrator chose
    public function testAnAccountAlreadyTiedIsMoved(): void
    {
        $this->target()->acceptInvitation($this->uid('I2'), $this->user(1));
        $this->entityManager->flush();

        $this->assertSame($this->uid('I2'), $this->account(1)?->getUid());
        $this->assertCount(1, $this->entityManager->getRepository(Account::class)->findAll());
    }

    // A person an import removed since the invitation left never keeps their holder out
    public function testAPersonGoneTiesNothing(): void
    {
        $this->assertNull($this->target()->acceptInvitation('I999', $this->user(2)));
        $this->entityManager->flush();

        $this->assertNull($this->account(2));
    }

    // A sheet another account was tied to since the invitation left keeps its tie, the unique id never failing the holder's entry
    public function testASheetTiedMeanwhileTiesNothing(): void
    {
        $this->assertNull($this->target()->acceptInvitation($this->uid('I1'), $this->user(2)));
        $this->entityManager->flush();

        $this->assertNull($this->account(2));
        $this->assertSame($this->uid('I1'), $this->account(1)?->getUid());
    }

    // The uid of the person holding this id in the demo tree
    private function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }

    private function account(int $userId): ?Account
    {
        return $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $userId]);
    }

    private function user(int $id): UserInterface
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function target(): PersonInvitationTarget
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new PersonInvitationTarget(new PersonRepository($registry), new AccountRepository($registry), $this->entityManager, TestTwig::urlGenerator(), new MockClock('2026-06-15'));
    }
}
