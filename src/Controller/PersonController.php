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
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\AccountRepository;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\GenealogyBundle\Service\FactFinder;
use c975L\GenealogyBundle\Service\FamilyCircle;
use c975L\GenealogyBundle\Service\SheetReferences;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// The members' pages of the tree: a person's sheet, the member's own, and the choice by which a member says who they are in it
#[IsGranted('ROLE_USER')]
class PersonController extends AbstractController
{
    public function __construct(
        private readonly PersonRepository $personRepository,
        private readonly FamilyCircle $familyCircle,
        private readonly FactFinder $factFinder,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // A person's sheet: their life, their notes, the sources they are read in, their links and associations, and their close family
    #[Route(
        path: '/personne/{xref}',
        name: 'genealogy_person',
        requirements: ['xref' => Person::XREF_REQUIREMENT],
        methods: ['GET']
    )]
    public function person(SheetReferences $sheetReferences, string $xref): Response
    {
        $person = $this->personRepository->findOneByXref($xref);
        if (!$person instanceof Person) {
            throw $this->createNotFoundException('Person not found');
        }
        $circle = $this->familyCircle->of($person);

        return $this->render('@c975LGenealogy/person/show.html.twig', [
            'person' => $person,
            'circle' => $circle,
            'facts' => $this->factFinder->of($person),
            'sources' => $sheetReferences->sources($person, array_column($circle['unions'], 'family')),
            'associates' => $sheetReferences->associates($person),
        ]);
    }

    // MY SHEET - the sheet of the person the member is in the tree, the search where they find themselves when not tied yet or asking to change it
    #[Route(
        path: '/ma-fiche',
        name: 'genealogy_my_sheet',
        methods: ['GET']
    )]
    public function mySheet(Request $request, AccountRepository $accountRepository): Response
    {
        $user = $this->getUser();
        $xref = $user instanceof UserInterface && null !== $user->getId() ? $accountRepository->findXrefOf((int) $user->getId()) : null;
        if (null !== $xref && !$request->query->getBoolean('changer')) {
            return $this->redirectToRoute('genealogy_person', ['xref' => $xref]);
        }

        return $this->render('@c975LGenealogy/person/my_sheet.html.twig');
    }

    // WHO AM I - the member says who they are in the tree from « My sheet », which an administrator can still change on the back office, and finds their sheet; a refused choice leads back to « My sheet »
    #[Route(
        path: '/qui-suis-je',
        name: 'genealogy_claim',
        methods: ['POST']
    )]
    public function claim(Request $request): Response
    {
        $user = $this->getUser();
        $xref = $request->request->getString('xref');
        if (!$this->isCsrfTokenValid('genealogy_claim', $request->request->getString('_token')) || !$user instanceof UserInterface || null === $user->getId() || !$this->personRepository->findOneByXref($xref) instanceof Person) {
            return $this->redirectToRoute('genealogy_my_sheet');
        }

        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['userId' => $user->getId()]) ?? new Account()->setUserId((int) $user->getId());
        $this->entityManager->persist($account->setXref($xref));
        $this->entityManager->flush();

        return $this->redirectToRoute('genealogy_person', ['xref' => $xref]);
    }
}
