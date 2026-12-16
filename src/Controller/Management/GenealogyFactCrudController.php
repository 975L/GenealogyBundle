<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Gedcom\FactDetector;
use c975L\GenealogyBundle\Repository\PersonRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// The notable facts and stories of the people of the tree, written by the site's editors or found by the imports, and shown on the sheets unless hidden
/** @extends AbstractCrudController<Fact> */
class GenealogyFactCrudController extends AbstractCrudController
{
    use GenealogyCrudTrait;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
        private readonly PersonRepository $personRepository,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Fact::class;
    }

    // A new fact is dated today
    #[\Override]
    public function createEntity(string $entityFqcn): Fact
    {
        return new Fact()->setDate(new \DateTimeImmutable('today'));
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('label.genealogy_fact', [], 'genealogy'))
            ->setEntityLabelInPlural(t('label.genealogy_facts', [], 'genealogy'))
            ->setEntityPermission($this->roleNeeded())
            ->setDefaultSort(['date' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(['person', 'xref', 'content'])
            ->setHelp(Crud::PAGE_INDEX, t('label.info_genealogy_facts', [], 'genealogy'))
            ->showEntityActionsInlined();
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield DateField::new('date', t('label.genealogy_fact_date', [], 'genealogy'));
        yield TextField::new('person', t('label.genealogy_fact_person', [], 'genealogy'))
            ->setHelp(t('label.genealogy_fact_person_help', [], 'genealogy'));

        $people = $this->personChoices();
        yield ChoiceField::new('xref', t('label.genealogy_fact_xref', [], 'genealogy'))
            ->setChoices($people)
            ->autocomplete()
            ->setRequired(false)
            ->setHelp(t('label.genealogy_fact_xref_help', [], 'genealogy'))
            ->formatValue(static fn (?string $value): string => (string) (array_search($value, $people, true) ?: $value));
        yield TextareaField::new('content', t('label.genealogy_fact_content', [], 'genealogy'));
        yield TextField::new('relationship', t('label.genealogy_fact_relationship_label', [], 'genealogy'))
            ->hideOnIndex();
        yield ChoiceField::new('rule', t('label.genealogy_fact_rule', [], 'genealogy'))
            ->setTranslatableChoices(array_combine(FactDetector::RULES, array_map(static fn (string $rule): TranslatableMessage => t('label.genealogy_fact_rule_name_' . $rule, [], 'genealogy'), FactDetector::RULES)))
            ->setDisabled()
            ->hideWhenCreating()
            ->setHelp(t('label.genealogy_fact_rule_help', [], 'genealogy'));
        yield BooleanField::new('hidden', t('label.genealogy_fact_hidden', [], 'genealogy'))
            ->setHelp(t('label.genealogy_fact_hidden_help', [], 'genealogy'));
    }

    // The role writing facts: the site's editors, as for its other content
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-editor');
    }
}
