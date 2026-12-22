<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Management;

use c975L\ConfigBundle\Management\MenuProviderInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GedcomController;
use c975L\GenealogyBundle\Controller\Management\GenealogyAccountCrudController;
use c975L\GenealogyBundle\Controller\Management\GenealogyFactCrudController;
use c975L\GenealogyBundle\Controller\Management\GenealogyNewsCrudController;
use c975L\GenealogyBundle\Controller\Management\GenealogyUnfoundRecordCrudController;
use c975L\GenealogyBundle\Controller\Management\TreeCheckController;

// The screen taking the GEDCOM, the facts written about the people, the news of what was added, the records searched for in vain, the checks of the tree, and the screen tying members' accounts to who they are in the tree: the tree itself is edited in the genealogy software, never here
class MenuProvider implements MenuProviderInterface
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    public function getMenuSection(): array
    {
        return [
            'label' => 'label.genealogy',
            'translation_domain' => 'genealogy',
            'icon' => 'fas fa-sitemap',
        ];
    }

    public function getMenus(): array
    {
        return [
            'genealogy_gedcom' => [
                'controller' => GedcomController::class,
                'label' => 'label.genealogy_gedcom',
                'narration' => 'narration.genealogy_gedcom',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-file-import',
                'description' => 'label.info_genealogy_gedcom',
                'role' => (string) $this->configService->get('site-role-admin'),
                'first' => true,
            ],
            'genealogy_fact' => [
                'controller' => GenealogyFactCrudController::class,
                'label' => 'label.genealogy_facts',
                'narration' => 'narration.genealogy_facts',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-feather',
                'description' => 'label.info_genealogy_facts',
                'role' => (string) $this->configService->get('site-role-editor'),
            ],
            'genealogy_news' => [
                'controller' => GenealogyNewsCrudController::class,
                'label' => 'label.genealogy_news',
                'narration' => 'narration.genealogy_news',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-bullhorn',
                'description' => 'label.info_genealogy_news',
                'role' => (string) $this->configService->get('site-role-editor'),
            ],
            'genealogy_unfound_record' => [
                'controller' => GenealogyUnfoundRecordCrudController::class,
                'label' => 'label.genealogy_unfound_records',
                'narration' => 'narration.genealogy_unfound_records',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-magnifying-glass-minus',
                'description' => 'label.info_genealogy_unfound_records',
                'role' => (string) $this->configService->get('site-role-editor'),
            ],
            'genealogy_tree_checks' => [
                'controller' => TreeCheckController::class,
                'label' => 'label.genealogy_tree_checks',
                'narration' => 'narration.genealogy_tree_checks',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-list-check',
                'description' => 'label.info_genealogy_tree_checks',
                'role' => (string) $this->configService->get('site-role-editor'),
            ],
            'genealogy_account' => [
                'controller' => GenealogyAccountCrudController::class,
                'label' => 'label.genealogy_accounts',
                'narration' => 'narration.genealogy_accounts',
                'translation_domain' => 'genealogy',
                'icon' => 'fas fa-user-tag',
                'description' => 'label.info_genealogy_accounts',
                'role' => (string) $this->configService->get('site-role-admin'),
            ],
        ];
    }

    public function getLinks(): array
    {
        return [];
    }
}
