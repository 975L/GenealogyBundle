<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Controller\LineageController;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\GenealogyBundle\Service\AncestorPlaces;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use c975L\UiBundle\Service\PrivateFileResponseFactoryInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

// The kinship of a person with the member by default, with the person chosen otherwise, the search alone on the member's own sheet or for someone unknown; an unknown person answering 404; the unions of relatives, the drawing of each, none for a union of strangers
#[RequiresPhpExtension('pdo_sqlite')]
class LineageControllerTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    // What the page was drawn with
    /** @var array<string, mixed> */
    private array $context = [];

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withTiedMember();
    }

    public function testTheMemberByDefault(): void
    {
        $this->assertSame('I1', $this->kinship(1, 'I3'));
    }

    public function testThePersonChosen(): void
    {
        $this->assertSame('I5', $this->kinship(1, 'I3', ['avec' => 'I5']));
        $this->assertSame('I5', $this->kinship(2, 'I3', ['avec' => 'I5']));
    }

    public function testTheSearchAloneOtherwise(): void
    {
        $this->assertNull($this->kinship(1, 'I1'));
        $this->assertNull($this->kinship(2, 'I3'));
        $this->assertNull($this->kinship(1, 'I3', ['avec' => 'I999']));
        $this->assertSame('martin', $this->context['query'] ?? null);
    }

    public function testAnUnknownPerson(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->kinship(1, 'I999');
    }

    public function testTheUnionsOfRelatives(): void
    {
        $this->assertSame('@c975LGenealogy/lineage/implexes.html.twig', $this->controller(1)->implexes()->getContent());
    }

    public function testTheDrawingOfAUnionOfRelatives(): void
    {
        $folder = sys_get_temp_dir() . '/genealogy-implexes-' . bin2hex(random_bytes(4));
        $this->entityManager = $this->kinshipTree();
        $chartStore = new ChartStore($this->entityManager, TestTwig::wheelPdf(), TestTwig::treePdf(), TestTwig::implexPdf(), TestTwig::translator(), $folder);
        $files = $this->createStub(PrivateFileResponseFactoryInterface::class);
        $files->method('createInlineResponse')->willReturnCallback(static fn (string $path, ?string $name): BinaryFileResponse => new BinaryFileResponse($path, headers: ['X-Name' => (string) $name]));
        try {
            $response = $this->controller(1)->implexPdf($chartStore, $files, 'F8');
            $this->assertSame('implexe-F8.pdf', $response->headers->get('X-Name'));
            $this->expectException(NotFoundHttpException::class);
            $this->controller(1)->implexPdf($chartStore, $files, 'F5');
        } finally {
            new Filesystem()->remove($folder);
        }
    }

    public function testTheAncestorMap(): void
    {
        $this->controller(1)->ancestorMap('I3');

        $this->assertSame('I3', $this->context['person']->getXref());
        $this->expectException(NotFoundHttpException::class);
        $this->controller(1)->ancestorMap('I999');
    }

    public function testThePinOfAGeneration(): void
    {
        $response = $this->controller(1)->ancestorPin(3);

        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertSame(['generation' => 3, 'color' => '#b7950b'], $this->context);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function testThePreviewOfTheAncestorMap(): void
    {
        $response = $this->controller(1)->ancestorMapPreview(new AncestorPlaces($this->entityManager), new TagAwareAdapter(new ArrayAdapter()), 'I1');

        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertCount(7, $this->context['sketch']['dots']);
        $this->expectException(NotFoundHttpException::class);
        $this->controller(1)->ancestorMapPreview(new AncestorPlaces($this->entityManager), new TagAwareAdapter(new ArrayAdapter()), 'I999');
    }

    public function testTheImplexesOfTheAncestors(): void
    {
        $this->controller(1)->ancestorImplexes('I3');

        $this->assertSame('I3', $this->context['person']->getXref());
        $this->expectException(NotFoundHttpException::class);
        $this->controller(1)->ancestorImplexes('I999');
    }

    // The preview of the implexes: the curve drawn without words, kept by the member's browser
    public function testThePreviewOfTheImplexes(): void
    {
        $response = $this->controller(1)->ancestorImplexesPreview(new AncestorImplexes($this->entityManager), new TagAwareAdapter(new ArrayAdapter()), 'I1');

        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertFalse($this->context['curve']['labels']);
        $this->assertCount(4, $this->context['curve']['bars']);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->expectException(NotFoundHttpException::class);
        $this->controller(1)->ancestorImplexesPreview(new AncestorImplexes($this->entityManager), new TagAwareAdapter(new ArrayAdapter()), 'I999');
    }

    // The id of the other person the page was drawn with
    /** @param array<string, string> $query */
    private function kinship(int $userId, string $xref, array $query = []): ?string
    {
        $this->controller($userId)->kinship(new Request($query + ['qui' => 'martin']), new AccountRepository($this->registry()), $xref);
        $other = $this->context['other'] ?? null;

        return $other instanceof Person ? $other->getXref() : null;
    }

    private function controller(int $userId): LineageController
    {
        $controller = new LineageController(new PersonRepository($this->registry()));
        $tokenStorage = new TokenStorage();
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($userId);
        $user->method('getRoles')->willReturn(['ROLE_USER']);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $template, array $context): string {
            $this->context = $context;

            return $template;
        });
        $container->set('twig', $twig);
        $controller->setContainer($container);

        return $controller;
    }

    private function registry(): ManagerRegistry
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return $registry;
    }
}
