<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller;

use c975L\GenealogyBundle\Controller\TreeController;
use c975L\GenealogyBundle\Service\EventActs;
use c975L\GenealogyBundle\Service\TreeGraph;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// The tree around a person drawn as an SVG, every box opening the tree around its own person, the tree in 3D and its data, and no tree around someone unknown
#[RequiresPhpExtension('pdo_sqlite')]
class TreeControllerTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::withDemoTree();
    }

    public function testTheTreeAroundAPerson(): void
    {
        $html = (string) $this->controller()->tree($this->uid('I1'))->getContent();

        $this->assertStringContainsString('<svg class="genealogy-chart__drawing"', $html);
        $this->assertStringContainsString('genealogy-chart__person--root', $html);
        $this->assertStringContainsString('href="/genealogy_tree/' . $this->uid('I8') . '"', $html);
        $this->assertStringContainsString('href="/genealogy_person/' . $this->uid('I1') . '"', $html);
    }

    // The preview is the same tree as a picture, coloured by attributes, without names
    public function testThePreviewOfTheTree(): void
    {
        $response = $this->controller()->preview($this->uid('I1'));

        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('<rect ', (string) $response->getContent());
        $this->assertStringContainsString('fill="#d6e2f1"', (string) $response->getContent());
        $this->assertStringNotContainsString('MARTIN', (string) $response->getContent());
    }

    // Everyone, the lines joining them and the unions dated by the day they joined the tree, for the cursor, hidden until its script finds days to go through
    public function testTheTreeDatedForTheCursor(): void
    {
        $html = (string) $this->controller()->tree($this->uid('I1'))->getContent();

        $this->assertStringContainsString('data-added="2024-01-14" data-xref="I1"', $html);
        $this->assertMatchesRegularExpression('/genealogy-chart__link" data-added="20\d\d-\d\d-\d\d"/', $html);
        $this->assertMatchesRegularExpression('/<g data-added="20\d\d-\d\d-\d\d"><text/', preg_replace('/>\s+</', '><', $html) ?? '');
        $this->assertMatchesRegularExpression('/data-cursor="tools"[^>]* hidden>/', $html);
        $this->assertStringContainsString('js/cursor.js', $html);
    }

    // The tree around a person grows from them: a parent known before them is shown with them, a line once both its ends are linked to them, and it is brought nearer by the same buttons as the wheel
    public function testTheTreeGrowingFromItsPerson(): void
    {
        $html = (string) $this->controller()->tree($this->uid('I3'))->getContent();

        $this->assertStringContainsString('data-added="2024-02-02" data-xref="I3"', $html);
        $this->assertStringContainsString('data-added="2024-02-02" data-xref="I1"', $html);
        $this->assertStringNotContainsString('data-added="2024-01-14"', $html);
        $this->assertStringContainsString('data-zoom="drawing"', $html);
        // The person alone marked as the centre a short screen opens on
        $this->assertSame(1, substr_count($html, 'data-zoom="centre"'));
        $this->assertStringContainsString('data-xref="I3" data-zoom="centre"', $html);
        $this->assertMatchesRegularExpression('/data-zoom="tools"[^>]* hidden>/', $html);
        $this->assertStringContainsString('js/zoom.js', $html);
    }

    // The wheel on the page: each ancestor opens their own, the centre the sheet of the person
    public function testTheWheelOfAPerson(): void
    {
        $html = (string) $this->controller()->wheel($this->uid('I3'))->getContent();

        $this->assertStringContainsString('href="/genealogy_wheel/' . $this->uid('I1') . '"', $html);
        $this->assertStringNotContainsString('href="/genealogy_wheel/' . $this->uid('I3') . '"', $html);
        $this->assertStringContainsString('data-added="2024-05-18" data-xref="I8"', $html);
        // An ancestor known before the person at the centre is shown with them, the wheel growing from its centre
        $this->assertStringContainsString('data-added="2024-02-02" data-xref="I1"', $html);
        $this->assertStringContainsString('data-zoom="drawing"', $html);
        $this->assertStringContainsString('<title>Louis MARTIN (', $html);
        $this->assertStringContainsString('class="genealogy-wheel__border"', $html);
        $this->assertSame(1, substr_count($html, 'data-zoom="centre"'));
        $this->assertStringContainsString('data-xref="I3" data-zoom="centre"', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringContainsString('js/zoom.js', $html);
    }

    public function testNoWheelOfSomeoneUnknown(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->wheel('I999');
    }

    public function testNoTreeAroundSomeoneUnknown(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tree('I999');
    }

    // The 3D tree is a page the browser draws on: the person in the centre, where the data is read, the scripts drawing it, the versioned url of three.js and the frame put full screen with the words of its button
    public function testTheTreeIn3dAroundAPerson(): void
    {
        $html = (string) $this->controller()->tree3d($this->uid('I1'))->getContent();

        $this->assertStringContainsString('data-root="' . $this->uid('I1') . '"', $html);
        $this->assertStringContainsString('data-data-url="/genealogy_tree_3d_data/"', $html);
        $this->assertStringContainsString('js/3d-force-graph.min.js', $html);
        $this->assertStringContainsString('data-three-url="/bundles/c975lgenealogy/js/three.core.min.js"', $html);
        $this->assertStringContainsString('type="module"', $html);
        $this->assertStringContainsString('Ascendants et descendants', $html);
        $this->assertStringContainsString('data-tree3d="frame"', $html);
        $this->assertStringContainsString('data-tree3d="fullscreen" aria-pressed="false" hidden>Plein écran</button>', $html);
        $this->assertStringContainsString('&quot;windowed&quot;:&quot;Quitter le plein \\u00e9cran&quot;', $html);
    }

    public function testNoTreeIn3dAroundSomeoneUnknown(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tree3d('I999');
    }

    // The data of the whole tree, private, answered "not modified" to a browser holding it already
    public function testTheDataOfTheTreeIn3d(): void
    {
        $graph = new TreeGraph($this->entityManager, new TagAwareAdapter(new ArrayAdapter()));
        $response = $this->controller()->tree3dData($graph, new Request());
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertContains($this->uid('I1'), array_column($data['people'], 0));
        $this->assertNotEmpty($data['families']);

        $request = new Request();
        $request->headers->set('If-None-Match', (string) $response->getEtag());
        $this->assertSame(304, $this->controller()->tree3dData($graph, $request)->getStatusCode());
    }

    private function controller(): TreeController
    {
        $controller = new TreeController($this->entityManager, TestTwig::translator(), new EventActs($this->entityManager, TestTwig::urlGenerator()));
        $container = new Container();
        $container->set('twig', TestTwig::create(null, $this->entityManager));
        $controller->setContainer($container);

        return $controller;
    }

    // The uid of the person holding this id in the demo tree
    private function uid(string $xref): string
    {
        return TestEntityManager::uidOf($this->entityManager, $xref);
    }
}
