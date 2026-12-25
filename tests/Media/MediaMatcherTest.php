<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Media;

use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\MediaMatcher;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

// A media finds its file by its name whatever the folders it was sent in, and never the file of another media
#[RequiresPhpExtension('pdo_sqlite')]
class MediaMatcherTest extends TestCase
{
    private string $folder;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/genealogy-match-' . bin2hex(random_bytes(4));
        $this->entityManager = TestEntityManager::create();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->folder);
    }

    /**
     * @param list<string> $written the paths of the GEDCOM
     * @param list<string> $files   the files of the media folder
     * @param list<string> $paths   the paths expected on the media
     * @param list<string> $missing
     */
    #[DataProvider('structures')]
    public function testAMediaFindsItsFile(array $written, array $files, array $paths, array $missing = []): void
    {
        $result = $this->match($written, $files);

        $this->assertSame($paths, $this->paths());
        $this->assertSame($missing, $result['missing']);
    }

    /** @return iterable<string, array{0: list<string>, 1: list<string>, 2: list<string>, 3?: list<string>}> */
    public static function structures(): iterable
    {
        yield 'absolute path, file in sub-folders' => [['C:\Users\me\Photos\item-1.jpg'], ['Photos/item-1.jpg'], ['Photos/item-1.jpg']];
        yield 'zip wrapped in a folder' => [['Photos/item-1.jpg'], ['Export/Photos/item-1.jpg'], ['Export/Photos/item-1.jpg']];
        yield 'folder kept flat' => [['Photos/item-1.jpg'], ['item-1.jpg'], ['item-1.jpg']];
        yield 'accents composed apart' => [["Photos/\u{e9}t\u{e9}.jpg"], ["Photos/e\u{301}te\u{301}.jpg"], ["Photos/e\u{301}te\u{301}.jpg"]];
        yield 'another case' => [['Photos/Item-1.JPG'], ['photos/item-1.jpg'], ['photos/item-1.jpg']];
        yield 'spaces encoded by GEDCOM 7' => [['Photos/item%201.jpg'], ['Export/Photos/item 1.jpg'], ['Export/Photos/item 1.jpg']];
        yield 'one name in two folders' => [['C:\me\A\item-1.jpg', 'C:\me\B\item-1.jpg'], ['Export/A/item-1.jpg', 'Export/B/item-1.jpg'], ['Export/A/item-1.jpg', 'Export/B/item-1.jpg']];
        yield 'one name at the root and in a folder' => [['C:\me\item-1.jpg', 'C:\me\B\item-1.jpg'], ['item-1.jpg', 'B/item-1.jpg'], ['item-1.jpg', 'B/item-1.jpg']];
        yield 'two files as close' => [['C:\me\item-1.jpg'], ['A/item-1.jpg', 'B/item-1.jpg'], ['item-1.jpg'], ['item-1.jpg']];
        yield 'the file of another media' => [['A/item-1.jpg', 'B/item-1.jpg'], ['A/item-1.jpg'], ['A/item-1.jpg', 'B/item-1.jpg'], ['B/item-1.jpg']];
        yield 'one file attached twice' => [['C:\me\A\item-1.jpg', 'C:\me\A\item-1.jpg'], ['A/item-1.jpg'], ['A/item-1.jpg', 'A/item-1.jpg']];
        yield 'numeric name' => [['C:\me\2024'], ['A/item-1.jpg'], ['2024'], ['2024']];
        yield 'an address on the web' => [['https://example.test/item-1.jpg'], [], ['https:/example.test/item-1.jpg']];
        yield 'an address on the web and a file of its name' => [['https://example.test/item-1.jpg'], ['Export/item-1.jpg'], ['Export/item-1.jpg']];
        yield 'an address on the web beside a media of its name' => [['https://example.test/item-1.jpg', 'Photos/item-1.jpg'], ['Export/item-1.jpg'], ['https:/example.test/item-1.jpg', 'Export/item-1.jpg']];
        yield 'no file sent' => [['Photos/item-1.jpg'], [], ['Photos/item-1.jpg'], ['Photos/item-1.jpg']];
        yield 'folder named in another encoding' => [['Photos/item-1.jpg'], ["Caf\xe9/item-1.jpg"], ['Photos/item-1.jpg'], ['Photos/item-1.jpg']];
        yield 'path longer than its column' => [['Photos/item-1.jpg'], [str_repeat(str_repeat('a', 200) . '/', 3) . 'item-1.jpg'], ['Photos/item-1.jpg'], ['Photos/item-1.jpg']];
        yield 'file named with the ids of its people' => [['Photos/item-1.jpg'], ['Photos/item-1-I1.jpg'], ['Photos/item-1.jpg']];
    }

    // A path already right is left as it is, a second pass changing nothing
    public function testASecondPassChangesNothing(): void
    {
        $this->assertSame(1, $this->match(['C:\me\Photos\item-1.jpg'], ['Photos/item-1.jpg'])['relinked']);

        $this->assertSame(['relinked' => 0, 'missing' => []], $this->matcher()->match($this->folder . '/tree.ged'));
    }

    /**
     * @param list<string> $written
     * @param list<string> $files
     *
     * @return array{relinked: int, missing: list<string>}
     */
    private function match(array $written, array $files): array
    {
        $gedcom = "0 HEAD\n";
        foreach ($written as $index => $path) {
            $gedcom .= \sprintf("0 @O%d@ OBJE\n1 FILE %s\n", $index, $path);
            $this->entityManager->persist(new Media('O' . $index)->setPath(RecordMapper::mediaPath($path, '')));
        }
        $this->entityManager->flush();

        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->folder . '/tree.ged', $gedcom . "0 TRLR\n");
        foreach ($files as $file) {
            $filesystem->dumpFile($this->folder . '/media/' . $file, 'picture');
        }

        return $this->matcher()->match($this->folder . '/tree.ged');
    }

    private function matcher(): MediaMatcher
    {
        return new MediaMatcher(new GedcomParser(), $this->entityManager, new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->folder . '/media']), '/'));
    }

    // The paths of the media as stored, in the order of the GEDCOM
    /** @return list<string> */
    private function paths(): array
    {
        $this->entityManager->clear();

        return array_map(static fn (Media $media): string => $media->getPath(), $this->entityManager->getRepository(Media::class)->findBy([], ['id' => 'ASC']));
    }
}
