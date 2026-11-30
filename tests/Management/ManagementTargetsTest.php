<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Test\ManagementTargetsTestCase;
use c975L\GenealogyBundle\Management\GenealogyGuidedProjectProvider;
use c975L\GenealogyBundle\Management\MenuProvider;

class ManagementTargetsTest extends ManagementTargetsTestCase
{
    protected function managementProviders(): iterable
    {
        return [
            new MenuProvider($this->createStub(ConfigServiceInterface::class)),
            // The guided projects generate their urls, so they take the recorder this test case reads them back from
            new GenealogyGuidedProjectProvider($this->createStub(ConfigServiceInterface::class), $this->urlGenerator(), $this->adminUrlGenerator()),
        ];
    }

    // The bundle's own screens on top of ConfigBundle's
    protected function controllerDirectories(): array
    {
        return [...parent::controllerDirectories(), \dirname(__DIR__, 2) . '/src/Controller/Management'];
    }
}
