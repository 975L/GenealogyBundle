<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller\Management;

use c975L\ConfigBundle\Management\EasyAdminActionHelper;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\NewsItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// The dated announcements of what was added to the genealogy, written by the site's editors, the history of the tree telling what the imports brought
/** @extends AbstractCrudController<NewsItem> */
class GenealogyNewsCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return NewsItem::class;
    }

    // A new news is dated today
    #[\Override]
    public function createEntity(string $entityFqcn): NewsItem
    {
        return new NewsItem()->setDate(new \DateTimeImmutable('today'));
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('label.genealogy_news_item', [], 'genealogy'))
            ->setEntityLabelInPlural(t('label.genealogy_news', [], 'genealogy'))
            ->setEntityPermission($this->roleNeeded())
            ->setDefaultSort(['date' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(['content', 'url'])
            ->setHelp(Crud::PAGE_INDEX, t('label.info_genealogy_news', [], 'genealogy'))
            ->showEntityActionsInlined();
    }

    // Every action behind the role of the screen, as icons
    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        foreach ([Action::INDEX, Action::NEW, Action::EDIT, Action::DELETE] as $action) {
            $actions->setPermission($action, $this->roleNeeded());
        }

        return EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield DateField::new('date', t('label.genealogy_news_date', [], 'genealogy'));
        yield TextareaField::new('content', t('label.genealogy_news_content', [], 'genealogy'));
        yield TextField::new('url', t('label.genealogy_news_url', [], 'genealogy'))
            ->setRequired(false)
            ->setFormTypeOption('attr.placeholder', '/noms')
            ->setHelp(t('label.genealogy_news_url_help', [], 'genealogy'));
    }

    // The role writing news: the site's editors, as for its other content
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-editor');
    }
}
