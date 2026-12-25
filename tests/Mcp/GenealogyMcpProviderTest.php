<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\GedzipReader;
use c975L\GenealogyBundle\Gedcom\ImportChecks;
use c975L\GenealogyBundle\Mcp\GenealogyMcpProvider;
use c975L\GenealogyBundle\Media\DocumentLibrary;
use c975L\GenealogyBundle\Media\MediaFiles;
use c975L\GenealogyBundle\Media\MediaMatcher;
use c975L\GenealogyBundle\Media\TranscriptionIndex;
use c975L\GenealogyBundle\Service\AncestorReliability;
use c975L\GenealogyBundle\Service\GedcomStore;
use c975L\GenealogyBundle\Service\MediaPeople;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use c975L\GenealogyBundle\Service\TreeCacheInvalidator;
use c975L\GenealogyBundle\Service\TreeCalendar;
use c975L\GenealogyBundle\Service\TreeHistory;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\Entity\TestUser;
use c975L\GenealogyBundle\Tests\Fixtures\RefusingGuardTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestConfig;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestFolders;
use c975L\GenealogyBundle\Tests\Fixtures\TestImporter;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

// The tree read as a member reads it, the ties between accounts and sheets written as on the back office, each behind the role of its screen
#[RequiresPhpExtension('pdo_sqlite')]
class GenealogyMcpProviderTest extends BookTestCase
{
    use RefusingGuardTrait;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/genealogy-mcp-' . bin2hex(random_bytes(4));
    }

    public function testTheToolsAreNamedAndOnlyTheTieWrites(): void
    {
        $tools = iterator_to_array($this->provider()->getMcpTools(), false);

        $this->assertSame(['genealogy_person_search', 'genealogy_person_get', 'genealogy_reliability', 'genealogy_agenda', 'genealogy_surname_list', 'genealogy_place_list', 'genealogy_media_list', 'genealogy_import_status', 'genealogy_account_list', 'genealogy_import', 'genealogy_import_checks', 'genealogy_import_check_resolve', 'genealogy_account_set'], array_map(static fn ($tool): string => $tool->name, $tools));
        $this->assertSame(['genealogy_import', 'genealogy_import_check_resolve', 'genealogy_account_set'], array_values(array_map(static fn ($tool): string => $tool->name, array_filter($tools, static fn ($tool): bool => $tool->writes))));
    }

    public function testAPersonIsFoundThenRead(): void
    {
        $provider = $this->provider();

        $this->assertSame([['uid' => $this->uid('I8'), 'xref' => 'I8', 'name' => 'Henri MARTIN', 'years' => '03/04/1921 – 09/10/1999']], $provider->search('henri martin'));
        $person = $provider->get('I1');
        $this->assertSame('M', $person['sex']);
        $this->assertSame(['I6', 'I7'], array_column($person['parents'], 'xref'));
        $this->assertSame('I2', $person['unions'][0]['spouse']['xref'] ?? null);
        $this->assertSame(['I3', 'I4'], array_column($person['unions'][0]['children'], 'xref'));
        $this->assertContains('BIRT', array_column($person['events'], 'kind'));
        $this->assertSame([], $person['otherNames']);
        $this->assertSame([['type' => 'aka', 'name' => 'Mariette ROUX']], $provider->get('I9')['otherNames']);
        $this->assertSame(['Apprenticed at fourteen in the workshop of a neighbour.'], array_column($provider->get('I8')['events'], 'notes', 'kind')['OCCU']);
        $this->assertContains(['surname' => 'MARTIN', 'count' => 7], $provider->surnames());
        $this->assertContains('Grenoble, France', array_column($provider->places(), 'name'));
    }

    // The ancestors of a person by generation, each with its level, and nobody for an unknown id
    public function testTheReliabilityOfTheAncestors(): void
    {
        $reliability = $this->provider()->reliability('I1');

        $this->assertSame(1, $reliability['generations'][0]['generation']);
        $this->assertSame(['number' => 1, 'xref' => 'I1'], array_intersect_key($reliability['generations'][0]['ancestors'][0], ['number' => 0, 'xref' => 0]));
        $this->assertSame(['I6', 'I7'], array_column($reliability['generations'][1]['ancestors'], 'xref'));
        $this->assertContains($reliability['generations'][1]['ancestors'][0]['level'], ['proven', 'sourced', 'unsourced']);

        $this->expectException(ToolCallException::class);
        $this->provider()->reliability('I999');
    }

    // The events of a month, each with its people, and a month out of the year refused
    public function testTheAgendaOfAMonth(): void
    {
        $events = $this->provider()->agenda(4);

        $this->assertNotEmpty($events);
        $this->assertSame([4], array_values(array_unique(array_column($events, 'month'))));
        $this->assertNotEmpty($events[0]['people'][0]['xref']);
        $this->assertSame([3], array_values(array_unique(array_column($this->provider()->agenda(4, 3), 'day'))));

        $this->expectException(ToolCallException::class);
        $this->provider()->agenda(13);
    }

    // A person's sources come with their title, beside the links and associations
    public function testThePersonsSourcesLinksAndAssociations(): void
    {
        $this->entityManager->persist(new Source('S1')->setTitle('Parish register'));
        $person = $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1']);
        $person?->setCitations([['source' => 'S1', 'page' => 'p. 4', 'note' => null]])->setLinks(['https://example.com/item-1'])->setAssociations([['xref' => 'I8', 'relation' => 'Godfather']]);
        $person?->getEvents()->first()?->setCitations([['source' => 'S9', 'page' => null, 'note' => 'Unknown source']]);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $read = $this->provider()->get('I1');
        $this->assertSame([['source' => 'S1', 'title' => 'Parish register', 'page' => 'p. 4', 'note' => null]], $read['sources']);
        $this->assertSame([['source' => 'S9', 'title' => null, 'page' => null, 'note' => 'Unknown source']], $read['events'][0]['sources']);
        $this->assertSame(['https://example.com/item-1'], $read['links']);
        $this->assertSame([['xref' => 'I8', 'relation' => 'Godfather']], $read['associations']);
    }

    public function testTheMediaAreListedWithTheirPeople(): void
    {
        $record = new Media('O1')->setPath('Records/b.jpg')->setTitle('Birth record');
        $photo = new Media('O2')->setPath('Photos/a.jpg')->setNote('Transcribed text');
        $cited = new Media('O3')->setPath('Records/c.jpg');
        $fileless = new Media('O4')->setPath('')->setNote('Noted without file');
        $this->entityManager->persist($record);
        $this->entityManager->persist($photo);
        $this->entityManager->persist($cited);
        $this->entityManager->persist($fileless);
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->setCitations([['source' => 'S1', 'page' => null, 'note' => 'Cited text', 'media' => 'O3']]);
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->replaceMedia([$record]);
        $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->replaceMedia([$photo]);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $provider = $this->provider();

        $all = $provider->media();
        $this->assertSame(4, $all['total']);
        $this->assertSame(['', 'Photos/a.jpg', 'Records/b.jpg', 'Records/c.jpg'], array_column($all['items'], 'path'));
        // The note of the citation carrying a scan is its transcription, the note of a media without file its own
        $this->assertSame('Cited text', $all['items'][3]['transcription']);
        $this->assertSame('Noted without file', $all['items'][0]['transcription']);
        $this->assertSame(['I6', 'I7'], array_column($all['items'][1]['people'], 'xref'));
        $this->assertSame('Transcribed text', $all['items'][1]['transcription']);
        $untranscribed = $provider->media(1, true);
        $this->assertSame(1, $untranscribed['total']);
        $this->assertSame(['I1'], array_column($untranscribed['items'][0]['people'], 'xref'));
        $this->assertSame([], $provider->media(2)['items']);
    }

    public function testSomeoneUnknownIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->get('I999');
    }

    public function testAnAccountIsTiedThenListed(): void
    {
        $this->entityManager->persist(new TestUser('member@example.test'));
        $this->entityManager->flush();
        $provider = $this->provider();

        $provider->setAccount('member@example.test', 'I1');
        $provider->setAccount('member@example.test', 'I3');

        $this->assertCount(1, $this->entityManager->getRepository(Account::class)->findAll());
        $this->assertSame([['account' => 1, 'identifier' => 'member@example.test', 'uid' => $this->uid('I3'), 'name' => 'Hugo MARTIN']], $provider->accounts());
    }

    public function testAnUnknownAccountIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->setAccount('nobody@example.test', 'I1');
    }

    public function testTheRoleOfTheScreenIsAsked(): void
    {
        $this->provider($this->refusingGuard())->search('martin');
    }

    private function provider(?McpGuard $guard = null): GenealogyMcpProvider
    {
        $translator = TestTwig::translator();

        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Medias');
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManager')->willReturn($this->entityManager);
        $mediaFiles = new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->folder . '/media']), '/');
        $store = new GedcomStore(TestImporter::create($this->entityManager, $configService), new LockFactory(new InMemoryStore()), new TreeCacheInvalidator($this->createStub(TagAwareCacheInterface::class)), new GedzipReader($mediaFiles, new TestConfig(['genealogy-media-root' => 'Medias'])), new TreeHistory($this->entityManager, $this->createStub(TagAwareCacheInterface::class)), $this->createStub(EventDispatcherInterface::class), new TestFolders(['gedcom' => $this->folder, 'inbox' => $this->folder . '/inbox']), new MediaMatcher(new GedcomParser(), $this->entityManager, $mediaFiles));

        return new GenealogyMcpProvider($this->entityManager, new PersonSearch($this->entityManager), new SurnameIndex($this->entityManager), new PlaceDirectory($this->entityManager), new GenealogyExtension($translator), $guard ?? $this->createStub(McpGuard::class), new MediaPeople($this->entityManager), $store, new ImportChecks($this->entityManager, new TreeCacheInvalidator($this->createStub(TagAwareCacheInterface::class)), TestEntityManager::uidBackfill($this->entityManager)), new AncestorReliability($this->entityManager), new TreeCalendar($this->entityManager, TestTwig::urlGenerator(), TestTwig::translator()), new DocumentLibrary(new MediaFiles(new TestConfig(['genealogy-media-folder' => $this->folder . '/media']), '/'), new TranscriptionIndex($this->entityManager)), $registry);
    }

    // A GEDCOM sent whole is imported as on the back office, a file holding nobody refused
    public function testAGedcomIsImported(): void
    {
        try {
            $report = $this->provider()->import((string) file_get_contents(\dirname(__DIR__) . '/Fixtures/tree.ged'));
            $this->assertFalse($report['unchanged']);
            $this->assertSame(4, $report['counts']['people']);
            $this->assertSame(['Records/Sample-Birth-Copy.jpg', 'Records/Sample-Birth.jpg'], $report['missing']);
            $this->assertTrue($this->provider()->import((string) file_get_contents(\dirname(__DIR__) . '/Fixtures/tree.ged'))['unchanged']);

            $this->expectException(ToolCallException::class);
            $this->provider()->import("0 HEAD\n0 TRLR\n");
        } finally {
            new Filesystem()->remove($this->folder);
        }
    }

    // A person whose names changed is listed to check, and answered as two people takes a uid of their own, a second answer refused
    public function testAPairToCheckIsListedThenAnswered(): void
    {
        try {
            $tree = (string) file_get_contents(\dirname(__DIR__) . '/Fixtures/tree.ged');
            $this->provider()->import($tree);
            $this->provider()->import(str_replace('1 NAME Mary /Example/', '1 NAME Item /Catalog/', $tree));
            $this->entityManager->clear();

            $checks = $this->provider()->checks();
            $this->assertCount(1, $checks);
            $this->assertSame(['kept', 'Item CATALOG', 'Mary EXAMPLE'], [$checks[0]['kind'], $checks[0]['name'], $checks[0]['formerName']]);
            $this->assertIsString($checks[0]['importedAt']);

            $uid = $this->provider()->resolveCheck((int) $checks[0]['log'], (int) $checks[0]['index'], 'different')['uid'];
            $this->assertNotSame($checks[0]['uid'], $uid);
            $this->assertSame([], $this->provider()->checks());

            $this->expectException(ToolCallException::class);
            $this->provider()->resolveCheck((int) $checks[0]['log'], (int) $checks[0]['index'], 'same');
        } finally {
            new Filesystem()->remove($this->folder);
        }
    }
}
