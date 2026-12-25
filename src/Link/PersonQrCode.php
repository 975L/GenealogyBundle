<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Link;

use c975L\UiBundle\Model\QrCodeOptions;
use c975L\UiBundle\Service\QrCodeGenerator;

// The QR code of an address of the tree printed on its PDFs, drawn without the cache, a tree of thousands of people leaving an entry for each otherwise
class PersonQrCode
{
    public function __construct(
        private readonly QrCodeGenerator $qrCodeGenerator,
    ) {
    }

    // The code inlined in the HTML a PDF is drawn from
    public function dataUri(string $url): string
    {
        return $this->qrCodeGenerator->generate($url, $this->options($url), [], false)->getDataUri();
    }

    // The code as pixels, for a PDF drawn without HTML
    public function pixels(string $url): \GdImage
    {
        return imagecreatefromstring($this->qrCodeGenerator->generate($url, $this->options($url), [], false)->content) ?: throw new \RuntimeException('The QR code cannot be read.');
    }

    // What tells this code from another, the PDFs drawn with the former one being drawn again when it changes; empty for the code of the bundle
    public function name(): string
    {
        return '';
    }

    // The room the picture takes on a chart whatever its scale (mm), for an application whose picture holds more than the code
    /** @return array{width: float, height: float} */
    public function size(string $url): array
    {
        return ['width' => 16.0, 'height' => 16.0];
    }

    // How the code is drawn, large enough for a print, the page around it standing for its margin, for an application to add its logo or a label
    protected function options(string $url): QrCodeOptions
    {
        return new QrCodeOptions(size: 300, margin: 0);
    }
}
