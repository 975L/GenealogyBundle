<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Management;

use c975L\ConfigBundle\Management\ShortcutProviderInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GenealogyShortcutController;
use c975L\GenealogyBundle\Service\PreparationRequest;
use Symfony\Contracts\Translation\TranslatorInterface;

// The tile asking the whole preparation again, among the maintenance ones, painted as a warning while the request waits for the scheduled run
class GenealogyShortcutProvider implements ShortcutProviderInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ConfigServiceInterface $configService,
        private readonly PreparationRequest $preparationRequest,
    ) {
    }

    public function getShortcuts(): array
    {
        $asked = $this->preparationRequest->isAsked();

        return [
            [
                'label' => $this->translator->trans($asked ? 'label.genealogy_prepare_asked' : 'label.genealogy_prepare_all', [], 'genealogy'),
                'icon' => 'fas fa-arrows-rotate',
                'route' => GenealogyShortcutController::PREPARE_ROUTE,
                'active' => false,
                'warning' => $asked,
                'role' => (string) $this->configService->get('site-role-admin'),
                'category' => ShortcutProviderInterface::CATEGORY_MAINTENANCE,
            ],
        ];
    }
}
