<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\UiBundle\Model\QrCodeOptions;
use c975L\UiBundle\Service\QrCodeGenerator;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

// The QR code of an application writing a line under its own, higher than wide
class TestQrCode extends PersonQrCode
{
    public function __construct(
        private readonly string $name = '',
    ) {
        parent::__construct(new QrCodeGenerator(new TagAwareAdapter(new ArrayAdapter())));
    }

    // The name given, telling one code from another
    public function name(): string
    {
        return $this->name;
    }

    // The room of the code and of its line
    public function size(string $url): array
    {
        return ['width' => 22.0, 'height' => 24.0];
    }

    // The code with a margin around it
    protected function options(string $url): QrCodeOptions
    {
        return new QrCodeOptions(size: 400, margin: 20, label: basename($url));
    }
}
