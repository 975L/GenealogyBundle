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
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Mcp\GenealogyMcpProvider;
use c975L\GenealogyBundle\Service\PersonSearch;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\Entity\TestUser;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The tree read as a member reads it, the ties between accounts and sheets written as on the back office, each behind the role of its screen
#[RequiresPhpExtension('pdo_sqlite')]
class GenealogyMcpProviderTest extends BookTestCase
{
    public function testTheToolsAreNamedAndOnlyTheTieWrites(): void
    {
        $tools = iterator_to_array($this->provider()->getMcpTools(), false);

        $this->assertSame(['genealogy_person_search', 'genealogy_person_get', 'genealogy_surname_list', 'genealogy_place_list', 'genealogy_media_list', 'genealogy_import_status', 'genealogy_account_list', 'genealogy_account_set'], array_map(static fn ($tool): string => $tool->name, $tools));
        $this->assertSame(['genealogy_account_set'], array_values(array_map(static fn ($tool): string => $tool->name, array_filter($tools, static fn ($tool): bool => $tool->writes))));
    }

    public function testAPersonIsFoundThenRead(): void
    {
        $provider = $this->provider();

        $this->assertSame([['xref' => 'I8', 'name' => 'Henri MARTIN', 'years' => '1921 – 1999']], $provider->search('henri martin'));
        $person = $provider->get('I1');
        $this->assertSame('M', $person['sex']);
        $this->assertSame(['I6', 'I7'], array_column($person['parents'], 'xref'));
        $this->assertSame('I2', $person['unions'][0]['spouse']['xref'] ?? null);
        $this->assertSame(['I3', 'I4'], array_column($person['unions'][0]['children'], 'xref'));
        $this->assertContains('BIRT', array_column($person['events'], 'kind'));
        $this->assertContains(['surname' => 'MARTIN', 'count' => 7], $provider->surnames());
        $this->assertContains('Grenoble, France', array_column($provider->places(), 'name'));
    }

    public function testTheMediaAreListedWithTheirPeople(): void
    {
        $record = new Media('O1')->setPath('Records/b.jpg')->setTitle('Birth record');
        $photo = new Media('O2')->setPath('Photos/a.jpg')->setNote('Transcribed text');
        $this->entityManager->persist($record);
        $this->entityManager->persist($photo);
        $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => 'I1'])?->replaceMedia([$record]);
        $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->replaceMedia([$photo]);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $provider = $this->provider();

        $all = $provider->media();
        $this->assertSame(2, $all['total']);
        $this->assertSame(['Photos/a.jpg', 'Records/b.jpg'], array_column($all['items'], 'path'));
        $this->assertSame(['I6', 'I7'], array_column($all['items'][0]['people'], 'xref'));
        $this->assertSame('Transcribed text', $all['items'][0]['transcription']);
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
        $this->assertSame([['account' => 1, 'identifier' => 'member@example.test', 'xref' => 'I3', 'name' => 'Hugo MARTIN']], $provider->accounts());
    }

    public function testAnUnknownAccountIsRefused(): void
    {
        $this->expectException(ToolCallException::class);
        $this->provider()->setAccount('nobody@example.test', 'I1');
    }

    public function testTheRoleOfTheScreenIsAsked(): void
    {
        $guard = $this->createStub(McpGuard::class);
        $guard->method('role')->willThrowException(new ToolCallException('refused'));

        $this->expectException(ToolCallException::class);
        $this->provider($guard)->search('martin');
    }

    private function provider(?McpGuard $guard = null): GenealogyMcpProvider
    {
        $translator = TestTwig::translator();

        return new GenealogyMcpProvider($this->entityManager, new PersonSearch($this->entityManager), new SurnameIndex($this->entityManager), new PlaceDirectory($this->entityManager), new GenealogyExtension($translator), $guard ?? $this->createStub(McpGuard::class));
    }
}
