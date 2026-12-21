<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Person;
use Symfony\Component\Filesystem\Filesystem;

// The PDF drawn for a person gathered in one zip to download at once: those the application lists on the sheet once drawn, one still to draw being left to its own page, then each chart worth drawing with its A4 sheets when it needs them and the implexes of the ancestors, drawn now when missing
class ChartArchive
{
    public function __construct(
        private readonly ChartCatalog $chartCatalog,
        private readonly ChartStore $chartStore,
        private readonly DocumentName $documentName,
    ) {
    }

    // The path of a temporary zip of the PDF of a person, for the caller to remove once sent, null when there is none to gather
    public function build(Person $person): ?string
    {
        $files = $this->files($person);
        if ([] === $files) {
            return null;
        }

        // The zip removed when it cannot be written whole, a file gone meanwhile failing its close
        $filesystem = new Filesystem();
        $path = $filesystem->tempnam(sys_get_temp_dir(), 'genealogy-', '.zip');
        $zip = new \ZipArchive();
        if (true === $zip->open($path, \ZipArchive::OVERWRITE)) {
            foreach ($files as $name => $file) {
                $zip->addFile($file, $name);
            }
            if ($zip->close()) {
                return $path;
            }
        }
        $filesystem->remove($path);

        throw new \RuntimeException(\sprintf('The zip "%s" could not be written.', $path));
    }

    // The PDF of a person by the name they take in the zip, the same as when opened one by one
    /** @return array<string, string> */
    public function files(Person $person): array
    {
        $uid = $person->getUid();
        $files = [];

        // The application's first, once drawn, then the charts
        foreach ($this->chartStore->added() as $chart) {
            $file = $chart->listed ? $this->chartStore->ready($chart->kind, $uid) : null;
            if (null !== $file) {
                $files[$this->documentName->titled($chart->folder, $person)] = $file;
            }
        }
        foreach ($this->chartCatalog->of($person) as $chart => $sheets) {
            if (null === $sheets) {
                continue;
            }
            foreach ($sheets ? [$chart, $chart . ChartStore::SHEETS] : [$chart] as $kind) {
                $file = $this->chartStore->get($kind, $uid);
                if (null !== $file) {
                    $files[$this->documentName->of($kind, $person)] = $file;
                }
            }
        }

        return $files;
    }
}
