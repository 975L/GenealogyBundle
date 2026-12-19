<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GedcomController;
use c975L\GenealogyBundle\Management\GenealogyGuidedProjectProvider;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class GenealogyGuidedProjectProviderTest extends TestCase
{
    // Each project sits in the 13000 block, at the role bar of the screen it walks, and only its opening step carries an url
    public function testProjectsStayInTheirBlockAndOpenOnTheirScreen(): void
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnMap([['site-role-admin', 'ROLE_ADMIN'], ['site-role-editor', 'ROLE_EDITOR']]);
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);

        $adminUrlGenerator = $this->createStub(AdminUrlGeneratorInterface::class);
        $adminUrlGenerator->method('unsetAll')->willReturnSelf();
        $controller = '';
        $adminUrlGenerator->method('setController')->willReturnCallback(static function (string $crud) use (&$controller, $adminUrlGenerator): AdminUrlGeneratorInterface {
            $controller = $crud;

            return $adminUrlGenerator;
        });
        $adminUrlGenerator->method('setAction')->willReturnSelf();
        $adminUrlGenerator->method('generateUrl')->willReturnCallback(static function () use (&$controller): string {
            return '/management/' . strtolower((string) preg_replace('/^.*\\\\(?:Genealogy)?(\w+)CrudController$/', '$1', $controller)) . '/new';
        });

        $projects = new GenealogyGuidedProjectProvider($configService, $urlGenerator, $adminUrlGenerator)->getGuidedProjects();
        $this->assertSame(['/' . GedcomController::ROUTE, '/management/account/new', '/management/invitation/new', '/management/fact/new', '/management/news/new', '/management/sharedblock/new', '/management'], array_map(static fn (array $project): string => $project['steps'][0]['url'], $projects));

        // Slugs, order and highlights fixed: a project renamed, moved or pointing elsewhere is a decision, not a drift
        $this->assertSame(['genealogy-gedcom' => 13010, 'genealogy-account' => 13020, 'genealogy-invite' => 13025, 'genealogy-fact' => 13030, 'genealogy-news' => 13040, 'genealogy-book-cover' => 13050, 'genealogy-prepare' => 13060], array_column($projects, 'order', 'slug'));
        $this->assertSame([
            'genealogy-gedcom' => ['#gedcom_import_file', 'form[name="gedcom_import"] button[type="submit"]'],
            'genealogy-account' => ['#Account_userId + .ts-wrapper', '#Account_xref + .ts-wrapper', 'button.action-saveAndReturn'],
            'genealogy-invite' => ['#Invitation_email'],
            'genealogy-fact' => ['#Fact_person', '#Fact_xref + .ts-wrapper', '#Fact_content', '#Fact_hidden', 'button.action-saveAndReturn'],
            'genealogy-news' => ['#NewsItem_content', '#NewsItem_url', 'button.action-saveAndReturn'],
            'genealogy-book-cover' => ['#SharedBlock_name', '[data-ui-sort-group="block"]:not([data-ui-move-target])', 'button.action-saveAndReturn'],
            'genealogy-prepare' => ['form[action$="/genealogy/prepare"] button'],
        ], array_combine(array_column($projects, 'slug'), array_map(static fn (array $project): array => array_values(array_filter(array_column($project['steps'], 'highlight'))), $projects)));
        foreach ($projects as $project) {
            $this->assertGreaterThanOrEqual(13000, $project['order']);
            $this->assertLessThan(14000, $project['order']);
            $this->assertSame(\in_array($project['slug'], ['genealogy-fact', 'genealogy-news', 'genealogy-book-cover'], true) ? 'ROLE_EDITOR' : 'ROLE_ADMIN', $project['role']);
            foreach (\array_slice($project['steps'], 1) as $step) {
                $this->assertArrayNotHasKey('url', $step);
            }
        }
    }
}
