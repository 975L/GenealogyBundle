<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\ConfigBundle\Controller\Management\InvitationCrudController;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Service\PersonInvitationTarget;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

// Where an administrator invites the person of a sheet from
class InvitationExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly ConfigServiceInterface $configService,
        private readonly AccountRepository $accountRepository,
        private readonly PersonInvitationTarget $invitationTarget,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    // The invitation screen already naming the person, null for anyone but an administrator, a person who cannot be invited or one an account is tied to already
    #[AsTwigFunction('genealogy_invitation_url')]
    public function url(Person $person): ?string
    {
        if (!$this->security->isGranted((string) $this->configService->get('site-role-admin')) || !$this->invitationTarget->isInvitable($person) || null !== $this->accountRepository->findOneBy(['xref' => $person->getXref()])) {
            return null;
        }

        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(InvitationCrudController::class)
            ->setAction(Action::NEW)
            ->set('target', PersonInvitationTarget::KEY)
            ->set('reference', $person->getXref())
            ->generateUrl();
    }
}
