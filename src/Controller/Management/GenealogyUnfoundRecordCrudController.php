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
use c975L\GenealogyBundle\Entity\UnfoundRecord;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// The records searched for in vain, marked from the missing sources: a note kept on each, and a mark deleted asks for the record again
/** @extends AbstractCrudController<UnfoundRecord> */
class GenealogyUnfoundRecordCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return UnfoundRecord::class;
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('label.genealogy_unfound_record', [], 'genealogy'))
            ->setEntityLabelInPlural(t('label.genealogy_unfound_records', [], 'genealogy'))
            ->setEntityPermission($this->roleNeeded())
            ->setDefaultSort(['createdAt' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(['label', 'xref', 'note'])
            ->setHelp(Crud::PAGE_INDEX, t('label.info_genealogy_unfound_records', [], 'genealogy'))
            ->showEntityActionsInlined();
    }

    // Marked through MCP only (missing_source_unfound_mark), never added here; every action behind the screen's role, as icons
    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW);
        foreach ([Action::INDEX, Action::EDIT, Action::DELETE] as $action) {
            $actions->setPermission($action, $this->roleNeeded());
        }

        return EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('label', t('label.genealogy_unfound_record', [], 'genealogy'))
            ->setFormTypeOption('disabled', true);
        yield TextField::new('xref', t('label.genealogy_fact_xref', [], 'genealogy'))
            ->setFormTypeOption('disabled', true);
        yield DateTimeField::new('createdAt', t('label.genealogy_unfound_record_date', [], 'genealogy'))
            ->hideOnForm();
        yield TextareaField::new('note', t('label.genealogy_unfound_record_note', [], 'genealogy'))
            ->setRequired(false)
            ->setHelp(t('label.genealogy_unfound_record_note_help', [], 'genealogy'));
    }

    // The role marking records: the site's editors, as for the facts
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-editor');
    }
}
