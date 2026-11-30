<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Book\FamilyTree;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Service\PersonSearch;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The members' pages of the tree: a person's sheet, and the member's own family once their account is tied to who they are in it
#[IsGranted('ROLE_USER')]
class PersonController extends AbstractController
{
    public function __construct(
        private readonly PersonRepository $personRepository,
        private readonly AccountRepository $accountRepository,
        private readonly FamilyCircle $familyCircle,
        private readonly FactFinder $factFinder,
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonSearch $personSearch,
    ) {
    }

    // A person's sheet: their life, their notes and their close family
    #[Route(
        path: '/personne/{xref}',
        name: 'genealogy_person',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function person(string $xref): Response
    {
        $person = $this->personRepository->findOneByXref($xref);
        if (!$person instanceof Person) {
            throw $this->createNotFoundException('Person not found');
        }

        return $this->render('@c975LGenealogy/person/show.html.twig', [
            'person' => $person,
            'circle' => $this->familyCircle->of($person),
            'facts' => $this->factFinder->of($person),
        ]);
    }

    // WHO AM I - the member says who they are in the tree, which an administrator can still change on the back office
    #[Route(
        path: '/ma-famille/qui-suis-je',
        name: 'genealogy_claim',
        methods: ['POST']
    )]
    public function claim(Request $request): Response
    {
        $user = $this->getUser();
        $xref = $request->request->getString('xref');
        if (!$this->isCsrfTokenValid('genealogy_claim', $request->request->getString('_token')) || !$user instanceof UserInterface || null === $user->getId() || !$this->personRepository->findOneByXref($xref) instanceof Person) {
            return $this->redirectToRoute('genealogy_my_family');
        }

        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $user->getId()]) ?? new Account()->setUserId((int) $user->getId());
        $this->entityManager->persist($account->setXref($xref));
        $this->entityManager->flush();

        return $this->redirectToRoute('genealogy_my_family');
    }

    // The member's own family: the coming birthdays, the close family and the stories of the ancestors of the person their account is tied to, a page saying to ask for it otherwise
    #[Route(
        path: '/ma-famille',
        name: 'genealogy_my_family',
        methods: ['GET']
    )]
    public function myFamily(Request $request): Response
    {
        $user = $this->getUser();
        $xref = $user instanceof UserInterface && null !== $user->getId() ? $this->accountRepository->findXrefOf((int) $user->getId()) : null;
        $person = null !== $xref ? $this->personRepository->findOneByXref($xref) : null;
        if (!$person instanceof Person) {
            $query = trim($request->query->getString('q'));

            return $this->render('@c975LGenealogy/family/unlinked.html.twig', [
                'query' => $query,
                'people' => '' !== $query ? $this->personSearch->search($query, 20) : [],
            ]);
        }

        return $this->render('@c975LGenealogy/family/my_family.html.twig', [
            'person' => $person,
            'circle' => $this->familyCircle->of($person),
            'birthdays' => $this->familyCircle->birthdays($person),
            'stories' => $this->factFinder->ofAncestors($person, FamilyTree::load($this->entityManager)),
        ]);
    }
}
