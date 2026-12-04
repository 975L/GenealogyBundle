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
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// The tree around a person drawn as an SVG, every box opening the tree around its own person, and no tree around someone unknown
#[RequiresPhpExtension('pdo_sqlite')]
class TreeControllerTest extends TestCase
{
    public function testTheTreeAroundAPerson(): void
    {
        $html = (string) $this->controller()->tree('I1')->getContent();

        $this->assertStringContainsString('<svg class="genealogy-chart__drawing"', $html);
        $this->assertStringContainsString('genealogy-chart__person--root', $html);
        $this->assertStringContainsString('href="/genealogy_tree/I8"', $html);
        $this->assertStringContainsString('href="/genealogy_person/I1"', $html);
    }

    // The preview is the same tree as a picture, coloured by attributes, without names
    public function testThePreviewOfTheTree(): void
    {
        $response = $this->controller()->preview('I1');

        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('<rect ', (string) $response->getContent());
        $this->assertStringContainsString('fill="#d6e2f1"', (string) $response->getContent());
        $this->assertStringNotContainsString('MARTIN', (string) $response->getContent());
    }

    public function testNoTreeAroundSomeoneUnknown(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->tree('I999');
    }

    private function controller(): TreeController
    {
        $entityManager = TestEntityManager::withDemoTree();
        $controller = new TreeController($entityManager, TestTwig::translator());
        $container = new Container();
        $container->set('twig', TestTwig::create(null, $entityManager));
        $controller->setContainer($container);

        return $controller;
    }
}
