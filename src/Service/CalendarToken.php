<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

// The token of the one tree of the site, read from the settings
#[AsAlias(CalendarTokenInterface::class)]
class CalendarToken implements CalendarTokenInterface
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // The "genealogy-calendar-token" setting
    public function get(): string
    {
        return (string) $this->configService->get('genealogy-calendar-token');
    }
}
