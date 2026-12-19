<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Management;

use c975L\ConfigBundle\Controller\Management\InvitationCrudController;
use c975L\ConfigBundle\Management\AbstractGuidedProjectProvider;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GedcomController;
use c975L\GenealogyBundle\Controller\Management\GenealogyAccountCrudController;
use c975L\GenealogyBundle\Controller\Management\GenealogyFactCrudController;
use c975L\GenealogyBundle\Controller\Management\GenealogyNewsCrudController;
use c975L\UiBundle\Controller\Management\SharedBlockCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// This bundle's guided projects, in the 13000 block GuidedProjectProviderInterface reserves them. Only the opening step carries an url
class GenealogyGuidedProjectProvider extends AbstractGuidedProjectProvider
{
    protected const string TRANSLATION_DOMAIN = 'genealogy';

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public function getGuidedProjects(): array
    {
        return [
            $this->gedcomProject(),
            $this->accountProject(),
            $this->inviteProject(),
            $this->factProject(),
            $this->newsProject(),
            $this->bookCoverProject(),
            $this->prepareProject(),
        ];
    }

    // Sending the GEDCOM exported by the genealogy software, which replaces the tree of the site
    private function gedcomProject(): array
    {
        return self::project('genealogy_gedcom', 13010, (string) $this->configService->get('site-role-admin'), [
            ['key' => 'open', 'url' => $this->urlGenerator->generate(GedcomController::ROUTE)],
            ['key' => 'file', 'highlight' => '#gedcom_import_file'],
            ['key' => 'import', 'highlight' => 'form[name="gedcom_import"] button[type="submit"]'],
            ['key' => 'done'],
        ]);
    }

    // Tying an approved member's account to who they are in the tree, which leads the block "My sheet" to their own sheet
    private function accountProject(): array
    {
        $url = $this->adminUrlGenerator->unsetAll()->setController(GenealogyAccountCrudController::class)->setAction(Action::NEW)->generateUrl();

        return self::project('genealogy_account', 13020, (string) $this->configService->get('site-role-admin'), [
            ['key' => 'open', 'url' => $url],
            ['key' => 'user', 'highlight' => '#Account_userId + .ts-wrapper'],
            ['key' => 'person', 'highlight' => '#Account_xref + .ts-wrapper'],
            ['key' => 'save', 'highlight' => 'button.action-saveAndReturn'],
        ]);
    }

    // Inviting a relative from their sheet, the one place the invitation learns who they are in the tree from: the project opens on the list the invitation then waits in
    private function inviteProject(): array
    {
        $url = $this->adminUrlGenerator->unsetAll()->setController(InvitationCrudController::class)->setAction(Action::INDEX)->generateUrl();

        return self::project('genealogy_invite', 13025, (string) $this->configService->get('site-role-admin'), [
            ['key' => 'open', 'url' => $url],
            ['key' => 'sheet'],
            ['key' => 'email', 'highlight' => '#Invitation_email'],
            ['key' => 'done'],
        ]);
    }

    // Writing a fact about a person of the tree, which their sheet then shows unless it is hidden, as one an import found and not worth telling
    private function factProject(): array
    {
        $url = $this->adminUrlGenerator->unsetAll()->setController(GenealogyFactCrudController::class)->setAction(Action::NEW)->generateUrl();

        return self::project('genealogy_fact', 13030, (string) $this->configService->get('site-role-editor'), [
            ['key' => 'open', 'url' => $url],
            ['key' => 'person', 'highlight' => '#Fact_person'],
            ['key' => 'xref', 'highlight' => '#Fact_xref + .ts-wrapper'],
            ['key' => 'content', 'highlight' => '#Fact_content'],
            ['key' => 'hidden', 'highlight' => '#Fact_hidden'],
            ['key' => 'save', 'highlight' => 'button.action-saveAndReturn'],
        ]);
    }

    // Announcing what was added to the genealogy, which the pages listing the news then show
    private function newsProject(): array
    {
        $url = $this->adminUrlGenerator->unsetAll()->setController(GenealogyNewsCrudController::class)->setAction(Action::NEW)->generateUrl();

        return self::project('genealogy_news', 13040, (string) $this->configService->get('site-role-editor'), [
            ['key' => 'open', 'url' => $url],
            ['key' => 'content', 'highlight' => '#NewsItem_content'],
            ['key' => 'url', 'highlight' => '#NewsItem_url'],
            ['key' => 'save', 'highlight' => 'button.action-saveAndReturn'],
        ]);
    }

    // Composing the cover of the books as the shared block they read, whose name sets its slug once and for all
    private function bookCoverProject(): array
    {
        $url = $this->adminUrlGenerator->unsetAll()->setController(SharedBlockCrudController::class)->setAction(Action::NEW)->generateUrl();

        return self::project('genealogy_book_cover', 13050, (string) $this->configService->get('site-role-editor'), [
            ['key' => 'open', 'url' => $url],
            ['key' => 'name', 'highlight' => '#SharedBlock_name'],
            // The shared block's own collection, as UiBundle's shared block project points it
            ['key' => 'blocks', 'highlight' => '[data-ui-sort-group="block"]:not([data-ui-move-target])'],
            ['key' => 'save', 'highlight' => 'button.action-saveAndReturn'],
            ['key' => 'done'],
        ]);
    }

    // Asking the whole preparation again from the dashboard tile, after an update of the bundle changing the drawings
    private function prepareProject(): array
    {
        return self::project('genealogy_prepare', 13060, (string) $this->configService->get('site-role-admin'), [
            ['key' => 'open', 'url' => $this->urlGenerator->generate('management')],
            ['key' => 'run', 'highlight' => 'form[action$="/genealogy/prepare"] button'],
            ['key' => 'done'],
        ]);
    }
}
