<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\ImportLog;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\MediaFiles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

// The ancestor wheels of a person kept as PDF beside the books, as one poster and as A4 sheets: drawn once, named after the last import, the only thing a wheel changes with, the previous one of the same person removed
class WheelStore
{
    public const string WHEEL = 'roue';

    public const string WHEEL_SHEETS = 'roue-a4';

    public const array KINDS = [self::WHEEL, self::WHEEL_SHEETS];

    // Raised whenever the way a wheel is drawn changes
    private const int VERSION = 1;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WheelPdf $wheelPdf,
        #[Autowire('%kernel.project_dir%/private/medias/genealogy/livres')]
        private readonly string $folder,
    ) {
    }

    // The path of the wheel of a person, drawn when it is missing; null when nobody has this xref
    public function get(string $kind, string $xref): ?string
    {
        if (!\in_array($kind, self::KINDS, true) || null === $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref])) {
            return null;
        }
        $wheel = $this->folder . '/' . $kind . '-' . $xref . '-' . $this->fingerprint() . '.pdf';
        if (!is_file($wheel)) {
            $this->draw($kind, $xref, $wheel);
        }

        return $wheel;
    }

    // The last import and the drawing version
    private function fingerprint(): string
    {
        $import = $this->entityManager->getRepository(ImportLog::class)->findOneBy([], ['id' => \SortDirection::Descending])?->getId();

        return substr(hash('sha256', $import . '|' . self::VERSION), 0, 16);
    }

    // The wheel written aside then moved in place, so that a reader never meets half a file nor none while another drawing ends; the tree loaded only here
    private function draw(string $kind, string $xref, string $wheel): void
    {
        $person = FamilyTree::load($this->entityManager)->get($xref) ?? throw new \RuntimeException(\sprintf('Nobody has the id "%s".', $xref));
        $pdf = self::WHEEL === $kind ? $this->wheelPdf->poster($person) : $this->wheelPdf->sheets($person);

        $filesystem = new Filesystem();
        $filesystem->mkdir($this->folder);
        $temporary = $filesystem->tempnam($this->folder, 'wheel-', '.tmp');
        try {
            $filesystem->dumpFile($temporary, $pdf);
            $filesystem->remove(array_diff(MediaFiles::versions($this->folder, $kind . '-' . $xref, 'pdf'), [$wheel]));
            $filesystem->rename($temporary, $wheel, true);
        } finally {
            $filesystem->remove($temporary);
        }
    }
}
