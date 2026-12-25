<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\MediaMatcher;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// The media written inside the records of a GEDCOM, without a record of their own
class InlineMediaTest extends TestCase
{
    use KinshipTreeTrait;

    private const string TREE = <<<'GEDCOM'
        0 HEAD
        0 @I1@ INDI
        1 NAME Ann /ITEM/
        1 OBJE
        2 FORM jpg
        2 FILE C:\me\Photos\item-1.jpg
        2 TITL Portrait
        2 NOTE Written on the back
        1 BIRT
        2 DATE 1900
        2 OBJE
        3 FILE Records/item-2.jpg
        2 SOUR @S1@
        3 OBJE
        4 FILE Records/item-3.jpg
        1 OBJE @O1@
        1 OBJE @VOID@
        1 OBJE
        2 TITL Without a file
        0 @I2@ INDI
        1 NAME Bob /ITEM/
        1 OBJE
        2 FILE C:\me\Photos\item-1.jpg
        0 @S1@ SOUR
        1 TITL Register
        0 @O1@ OBJE
        1 FILE Photos/item-4.jpg
        0 TRLR
        GEDCOM;

    private string $folder;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-inline-' . bin2hex(random_bytes(4));
        $this->entityManager = TestEntityManager::create();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    // Each is attached to its person as a media pointed to is, one written twice being the same, the scan of a citation kept on it
    public function testTheyAreAttachedToTheirRecord(): void
    {
        $this->import(self::TREE);

        $this->assertSame(['Photos/item-4.jpg', 'Records/item-2.jpg', 'Records/item-3.jpg', 'item-1.jpg'], array_keys($this->ids()));
        $this->assertSame(['Photos/item-4.jpg', 'Records/item-2.jpg', 'Records/item-3.jpg', 'item-1.jpg'], $this->pathsOf('I1'));
        $this->assertSame(['item-1.jpg'], $this->pathsOf('I2'));

        $portrait = $this->entityManager->getRepository(Media::class)->findOneBy(['path' => 'item-1.jpg']);
        $this->assertSame(['Portrait', 'Written on the back'], [$portrait?->getTitle(), $portrait?->getNote()]);

        $birth = $this->person('I1')->getEvents()->first();
        $this->assertSame($this->ids()['Records/item-3.jpg'], false !== $birth ? array_column($birth->getCitations(), 'media', 'source')['S1'] ?? null : null);
    }

    // The id holds whatever is added before them or renumbered, and is one an address can carry
    public function testTheirIdsLastFromOneImportToTheNext(): void
    {
        $this->import(self::TREE);
        $before = $this->ids();
        $this->import(str_replace(['@I1@ INDI', '@I2@ INDI', '1 NAME Ann /ITEM/'], ['@I8@ INDI', '@I9@ INDI', "1 NAME Ann /ITEM/\n1 OBJE\n2 FILE Photos/item-0.jpg"], self::TREE));

        $this->assertSame($before, array_intersect_key($this->ids(), $before));
        $this->assertCount(\count($before) + 1, $this->ids());
        foreach ($this->ids() as $id) {
            $this->assertMatchesRegularExpression('/^\w{1,' . GedcomParser::XREF_LENGTH . '}$/', $id);
        }
    }

    // One OBJE holding several files gives a media for each
    public function testSeveralFilesUnderOneMedia(): void
    {
        $this->import("0 HEAD\n0 @I1@ INDI\n1 NAME Ann /ITEM/\n1 OBJE\n2 FILE item-1.jpg\n3 FORM jpg\n2 FILE item-2.jpg\n3 TITL Second\n0 TRLR\n");

        $this->assertSame(['item-1.jpg', 'item-2.jpg'], $this->pathsOf('I1'));
    }

    // They are tied to their file as the others, those without one listed
    public function testTheyAreTiedToTheirFile(): void
    {
        $this->import(self::TREE);
        foreach (['Export/Photos/item-1.jpg', 'Records/item-2.jpg', 'Photos/item-4.jpg'] as $file) {
            new Filesystem()->dumpFile($this->folder . '/media/' . $file, 'picture');
        }

        $report = new MediaMatcher(new GedcomParser(), $this->entityManager, new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->folder . '/media']), '/'))->match($this->folder . '/tree.ged');

        $this->assertSame(['relinked' => 1, 'missing' => ['Records/item-3.jpg']], $report);
        $this->assertSame(['Export/Photos/item-1.jpg'], $this->pathsOf('I2'));
    }

    private function import(string $gedcom): void
    {
        new Filesystem()->dumpFile($this->folder . '/tree.ged', $gedcom);
        $this->importer($this->entityManager)->import($this->folder . '/tree.ged');
        $this->entityManager->clear();
    }

    // The id of each media by its path
    /** @return array<string, string> */
    private function ids(): array
    {
        $ids = [];
        foreach ($this->entityManager->getRepository(Media::class)->findAll() as $media) {
            $ids[$media->getPath()] = $media->getXref();
        }
        ksort($ids);

        return $ids;
    }

    private function person(string $xref): Person
    {
        return $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw new \LogicException($xref);
    }

    /** @return list<string> */
    private function pathsOf(string $xref): array
    {
        $paths = array_values($this->person($xref)->getMedia()->map(static fn (Media $media): string => $media->getPath())->toArray());
        sort($paths);

        return $paths;
    }
}
