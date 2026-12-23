<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\ConfigBundle\Contract\InvitationTargetInterface;
use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// A relative invited from their sheet: the account they open by the link is tied to it, and they arrive on it
class PersonInvitationTarget implements InvitationTargetInterface
{
    public const string KEY = 'genealogy_person';

    public function __construct(
        private readonly PersonRepository $personRepository,
        private readonly AccountRepository $accountRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getInvitationTargetKey(): string
    {
        return self::KEY;
    }

    // The person with their id, which tells two namesakes apart
    public function getInvitationSubject(string $reference): ?string
    {
        $person = $this->personRepository->findOneByUidOrXref($reference);

        return $person instanceof Person && $this->isInvitable($person) ? sprintf('%s (%s)', $person->getFullName(), $person->getReference()) : null;
    }

    // The sheet the administrator chose replaces the one the account was tied to; a person an import removed since, or another account tied to meanwhile, is left to « My sheet »
    public function acceptInvitation(string $reference, UserInterface $user): ?string
    {
        $userId = (int) $user->getId();
        $uid = $this->personRepository->findOneByUidOrXref($reference)?->getUid();
        $holder = null !== $uid ? $this->accountRepository->findOneBy(['uid' => $uid]) : null;
        if (null === $uid || (null !== $holder && $holder->getUserId() !== $userId)) {
            return null;
        }

        $account = $this->accountRepository->findOneBy(['userId' => $userId]) ?? new Account()->setUserId($userId);
        $this->entityManager->persist($account->setUid($uid));

        return $this->urlGenerator->generate('genealogy_person', ['uid' => $uid]);
    }

    // Whether the person may still be there to read an email: no death recorded, nor a birth too old for it to be merely missing
    public function isInvitable(Person $person): bool
    {
        $birthYear = $person->getBirthYear();

        return !$person->isDeceased() && (null === $birthYear || (int) $this->clock->now()->format('Y') - $birthYear <= AncestorReliability::LONGEST_LIFE);
    }
}
