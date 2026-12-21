<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\EventListener;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\EventListener\LegacyXrefListener;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// An address written with the id of the file is sent, uncached, to the one of its uid, a tree stored before uids given them first, a 404 once nobody holds that id, a visitor left to the login
#[RequiresPhpExtension('pdo_sqlite')]
class LegacyXrefListenerTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = $this->kinshipTree();
    }

    // The request of a route with its parameters, once the listener ran for a member or a visitor
    private function request(string $route, string $uid, bool $member = true): RequestEvent
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $name, array $parameters): string => '/' . $name . '?' . http_build_query($parameters));
        $request = new Request(['page' => '2']);
        $request->attributes->add(['_route' => $route, '_route_params' => ['uid' => $uid]]);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($member);
        new LegacyXrefListener($this->entityManager, $urlGenerator, TestEntityManager::uidBackfill($this->entityManager), $authorizationChecker)($event);

        return $event;
    }

    // A person's id is sent to their uid, the query kept, never cached since an import may give the id to someone else
    public function testAPersonIdIsRedirectedToTheirUid(): void
    {
        $response = $this->request('genealogy_person', 'I1')->getResponse();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame('/genealogy_person?' . http_build_query(['uid' => TestEntityManager::uidOf($this->entityManager, 'I1'), 'page' => '2']), $response->getTargetUrl());
    }

    // The implex of a union is found by the union's id
    public function testAUnionIdIsRedirectedToItsUid(): void
    {
        $uid = $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F8'])?->getUid();

        $this->assertInstanceOf(RedirectResponse::class, $response = $this->request('genealogy_implex_pdf', 'F8')->getResponse());
        $this->assertStringContainsString((string) $uid, $response->getTargetUrl());
    }

    // A uid, or a route of another bundle, is left to its controller
    public function testAUidIsLeftAsItIs(): void
    {
        $this->assertNull($this->request('genealogy_person', TestEntityManager::uidOf($this->entityManager, 'I1'))->getResponse());
        $this->assertNull($this->request('site_page', 'I1')->getResponse());
    }

    // A tree stored before uids is given them by the first address naming a person, then sent to their new uid
    public function testATreeWithoutUidsIsGivenThemFirst(): void
    {
        $this->entityManager->createQuery('UPDATE ' . Person::class . ' p SET p.uid = NULL')->execute();
        $this->entityManager->clear();
        TestEntityManager::withSiteTables($this->entityManager);

        $response = $this->request('genealogy_person', 'I1')->getResponse();
        $uid = TestEntityManager::uidOf($this->entityManager, 'I1');

        $this->assertTrue(Person::isUid($uid));
        $this->assertSame(0, $this->entityManager->getRepository(Person::class)->count(['uid' => null]));
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString($uid, $response->getTargetUrl());
    }

    // An id nobody holds any longer is not found
    public function testAnIdNobodyHoldsIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->request('genealogy_person', 'I999');
    }

    // A visitor is left to the login of the controller, learning neither whether the id exists nor its uid, and giving no uid to a tree stored before them
    public function testAVisitorIsLeftToTheLogin(): void
    {
        $this->entityManager->createQuery('UPDATE ' . Person::class . ' p SET p.uid = NULL')->execute();

        $this->assertNull($this->request('genealogy_person', 'I1', false)->getResponse());
        $this->assertNull($this->request('genealogy_person', 'I999', false)->getResponse());
        $people = $this->entityManager->getRepository(Person::class);
        $this->assertSame($people->count([]), $people->count(['uid' => null]));
    }
}
