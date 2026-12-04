<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller\Management;

use c975L\ConfigBundle\Management\EasyAdminActionHelper;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\EventActs;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;

// What the screens pointing to a person share: every action behind the screen's role, as icons, and the people offered as choices
trait GenealogyCrudTrait
{
    // Every action behind the role of the screen, as icons
    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        foreach ([Action::INDEX, Action::NEW, Action::EDIT, Action::DELETE] as $action) {
            $actions->setPermission($action, $this->roleNeeded());
        }

        return EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator);
    }

    // The people as choices, the id the entity edited holds kept even once its person is gone from the tree
    /** @return array<string, string> */
    private function personChoices(): array
    {
        $current = $this->getContext()?->getEntity()->getInstance();

        return PersonRepository::withCurrent($this->personRepository->choices(EventActs::translator($this->translator)), $current instanceof Account || $current instanceof Fact ? $current->getXref() : null);
    }

    // The role the screen is behind
    abstract private function roleNeeded(): string;
}
