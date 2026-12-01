<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller\Management;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// Which account is which person of the tree: set by an administrator once a member's account is approved, so that the block "My sheet" leads to their own
/** @extends AbstractCrudController<Account> */
class GenealogyAccountCrudController extends AbstractCrudController
{
    use GenealogyCrudTrait;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonRepository $personRepository,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Account::class;
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular(t('label.genealogy_account', [], 'genealogy'))
            ->setEntityLabelInPlural(t('label.genealogy_accounts', [], 'genealogy'))
            ->setEntityPermission($this->roleNeeded())
            ->setDefaultSort(['id' => 'DESC'])
            ->setHelp(Crud::PAGE_INDEX, t('label.info_genealogy_accounts', [], 'genealogy'))
            ->showEntityActionsInlined();
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        $users = $this->users();
        yield ChoiceField::new('userId', t('label.genealogy_account_user', [], 'genealogy'))
            ->setChoices($users)
            ->autocomplete()
            ->formatValue(static fn (?int $value): string => (string) array_search($value, $users, true));

        $people = $this->personChoices();
        yield ChoiceField::new('xref', t('label.genealogy_account_person', [], 'genealogy'))
            ->setChoices($people)
            ->autocomplete()
            ->setHelp(t('label.genealogy_account_person_help', [], 'genealogy'))
            ->formatValue(static fn (?string $value): string => (string) (array_search($value, $people, true) ?: $value));
    }

    // The role tying accounts: the site's administrators, who approve them
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-admin');
    }

    // Every account as a choice, its identifier => its id
    /** @return array<string, int> */
    private function users(): array
    {
        $users = [];
        foreach ($this->entityManager->getRepository(UserInterface::class)->findAll() as $user) {
            if (null !== $user->getId()) {
                $users[$user->getUserIdentifier()] = (int) $user->getId();
            }
        }

        ksort($users);

        return $users;
    }
}
