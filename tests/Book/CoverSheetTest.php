<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Book;

use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The records held of a person and those missing, read off the files the tree attaches to them, and the sheet showing them
#[RequiresPhpExtension('pdo_sqlite')]
class CoverSheetTest extends BookTestCase
{
    // The spouse of I1 in the demo tree and one of their children
    private const string SPOUSE = 'I2';
    private const string CHILD = 'I3';

    private function attach(string $xref, string ...$paths): void
    {
        $media = [];
        foreach ($paths as $index => $path) {
            $this->entityManager->persist($media[] = new Media('O' . $xref . $index)->setPath($path)->setTitle(pathinfo($path, PATHINFO_FILENAME)));
        }
        TestEntityManager::person($this->entityManager, $xref)->replaceMedia($media);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    // An application whose QR code already tells the address leaves its line out of the head
    public function testAnApplicationLeavesTheAddressOut(): void
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $context = ['sheet' => TestTwig::coverSheet($this->entityManager)->context($this->person($tree, 'I1'), $tree)];
        $twig = TestTwig::create(new MediaFiles(new TestConfig(), sys_get_temp_dir() . '/genealogy-none'), $this->entityManager);
        $html = $twig->createTemplate("{% extends '@c975LGenealogy/book/_cover_sheet.html.twig' %}{% block url %}{% endblock %}")->render($context);

        $this->assertStringNotContainsString('cover-sheet__url', $html);
        $this->assertStringContainsString('cover-sheet__reference', $html);
        $this->assertStringContainsString('cover-sheet__url', $twig->render('@c975LGenealogy/book/_cover_sheet.html.twig', $context));
    }

    public function testEverythingIsMissingWithoutAnyFile(): void
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $person = $this->person($tree, 'I1');
        $records = TestTwig::personRecords($this->entityManager)->of($person, $tree);

        $this->assertSame([], $records['records']);
        $this->assertContains('birth', array_column($records['missing'], 'kind'));
        $this->assertSame($person->isDeceased() || null !== $person->getDeathYear(), \in_array('death', array_column($records['missing'], 'kind'), true));
    }

    // The scan and the PDF of one record are one entry leading to the PDF, the record of a child attached to their parent is not the parent's
    public function testTheRecordsOfAPersonAreTheirsAlone(): void
    {
        $this->attach('I1', 'Records/MartinLouis-ActeNaissance-1-I1.jpg', 'Records/MartinLouis-ActeNaissance-I1.pdf', 'Records/Martin-ActeNaissance-' . self::CHILD . '.pdf', 'Records/MartinLouis-Passeport-1990-I1.pdf', 'Photos/MartinLouis-1950-I1.jpg');
        $tree = FamilyTree::load($this->entityManager, true);
        $records = TestTwig::personRecords($this->entityManager)->of($this->person($tree, 'I1'), $tree);

        $this->assertSame(['birth'], array_column($records['records'], 'kind'));
        $this->assertSame('https://example.test/genealogy_document/records/MartinLouis-ActeNaissance-I1.pdf', $records['records'][0]['url']);
        $this->assertSame([], $records['records'][0]['details']);
        $this->assertNotNull($records['records'][0]['event']);
        $this->assertSame([['Passeport', ['1990']]], array_map(static fn (array $entry): array => [$entry['title'], $entry['details']], $records['documents']));
        $this->assertCount(1, $records['photos']);
        $this->assertNotContains('birth', array_column($records['missing'], 'kind'));
    }

    // The record of a union is kept with the first person it names, the other told so
    public function testTheRecordOfAUnionIsKeptWithTheFirstNamed(): void
    {
        $path = 'Records/Martin-Bernard-ActeMariage-I1-' . self::SPOUSE . '.pdf';
        $this->attach('I1', $path);
        $this->attach(self::SPOUSE, 'Records/Copy-Martin-Bernard-ActeMariage-I1-' . self::SPOUSE . '.pdf');
        $tree = FamilyTree::load($this->entityManager, true);
        $service = TestTwig::personRecords($this->entityManager);

        $first = $service->of($this->person($tree, 'I1'), $tree);
        $this->assertSame(['marriage'], array_column($first['records'], 'kind'));
        $this->assertNull($first['records'][0]['keeper']);
        $this->assertNotContains('marriage', array_column($first['missing'], 'kind'));
        $second = $service->of($this->person($tree, self::SPOUSE), $tree);
        $this->assertSame('I1', $second['records'][0]['keeper']?->getXref());
    }

    // A file telling nothing by its name is the record of the only event citing it, one cited for several is none
    public function testAScanIsTheRecordOfTheEventCitingIt(): void
    {
        $this->attach('I1', 'Records/item-1.jpg', 'Records/item-x.jpg');
        $person = TestEntityManager::person($this->entityManager, 'I1');
        $person->getEvent('BIRT')?->setCitations([['source' => 'S1', 'page' => null, 'note' => null, 'media' => 'OI10'], ['source' => 'S1', 'page' => null, 'note' => null, 'media' => 'OI11']]);
        $person->getEvent('OCCU')?->setCitations([['source' => 'S1', 'page' => null, 'note' => null, 'media' => 'OI11']]);
        $this->entityManager->flush();
        $tree = FamilyTree::load($this->entityManager, true);
        $records = TestTwig::personRecords($this->entityManager)->of($this->person($tree, 'I1'), $tree);

        $this->assertSame(['birth'], array_column($records['records'], 'kind'));
        $this->assertStringEndsWith('item-1.jpg', $records['records'][0]['url']);
    }

    // The sheet names the person, gives the address of their page and its QR code
    public function testTheSheet(): void
    {
        $this->attach('I1', 'Records/MartinLouis-ActeNaissance-I1.pdf', 'Photos/Portrait.jpg');
        $tree = FamilyTree::load($this->entityManager, true);
        $html = TestTwig::coverSheet($this->entityManager)->html($this->person($tree, 'I1'), $tree);

        // No portrait on the sheet, its QR code the only picture of its head
        $this->assertSame(1, substr_count(strstr((string) strstr($html, 'class="cover-sheet__head"'), '</table>', true) ?: '', '<img'));

        $this->assertStringContainsString('<div class="cover-sheet__surname">MARTIN</div>', $html);
        $this->assertStringContainsString('https://example.test/genealogy_person/' . $this->uid('I1') . '</a>', $html);
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertStringContainsString('<a href="https://example.test/genealogy_document/records/MartinLouis-ActeNaissance-I1.pdf">Acte de naissance', $html);
        $this->assertStringContainsString('<div class="cover-sheet__reference">I1</div>', $html);
        $this->assertStringContainsString('Claire BERNARD', $html);
        $this->assertStringContainsString('-I1.pdf · page {page} / {pages} · généré le 31/01/2026 14:05 UTC par', TestTwig::coverSheet($this->entityManager)->pdf($this->person($tree, 'I1'), $tree));
    }

    // A site serving the tree under addresses of its own gives the one printed and drawn as a QR code
    public function testTheAddressComesFromTheProvider(): void
    {
        $tree = FamilyTree::load($this->entityManager, true);
        $provider = new class implements PersonUrlProviderInterface {
            public function url(Person $person): string
            {
                return 'https://site.test/catalog/' . $person->getUid();
            }
        };
        $context = TestTwig::coverSheet($this->entityManager, null, $provider)->context($this->person($tree, 'I1'), $tree);

        $this->assertSame('https://site.test/catalog/' . $this->uid('I1'), $context['url']);
    }
}
