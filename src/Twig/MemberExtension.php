<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

// Who the signed-in member is in the tree, for the block « My sheet » and their own sheet, and where to write when they are not in it
class MemberExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly AccountRepository $accountRepository,
        private readonly PersonRepository $personRepository,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // The person the account of the member is tied to, null for a visitor, an account not tied yet or a person no longer in the tree
    #[AsTwigFunction('genealogy_me')]
    public function me(): ?Person
    {
        $user = $this->security->getUser();
        $uid = $user instanceof UserInterface && null !== $user->getId() ? $this->accountRepository->findUidOf((int) $user->getId()) : null;

        return null !== $uid ? $this->personRepository->findOneBy(['uid' => $uid]) : null;
    }

    // The site's contact page offered to a member who does not find themselves, null when none is set
    #[AsTwigFunction('genealogy_contact_url')]
    public function contactUrl(): ?string
    {
        return trim((string) $this->configService->get('genealogy-contact-url')) ?: null;
    }
}
