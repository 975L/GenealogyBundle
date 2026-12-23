<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\EventListener;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\UidBackfill;
use c975L\GenealogyBundle\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

// An address of the tree written with the id of the file, as before uids, sent to the one of its uid while a person or a union holds that id, a 404 otherwise; never cached, an import renumbering the ids, and left to the controller's login for a visitor, who learns nothing of the tree
#[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
class LegacyXrefListener
{
    // The route whose id is that of a union
    private const string FAMILY_ROUTE = 'genealogy_implex_pdf';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UidBackfill $uidBackfill,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    // Runs after the router, which gave the route and its parameters, and the firewall, which gave the user
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route');
        /** @var array<string, mixed> $parameters */
        $parameters = $request->attributes->get('_route_params', []);
        $xref = $parameters['uid'] ?? null;
        if (!$event->isMainRequest() || !str_starts_with($route, 'genealogy_') || !\is_string($xref) || Person::isUid($xref) || !$this->authorizationChecker->isGranted('ROLE_USER')) {
            return;
        }

        $record = self::FAMILY_ROUTE === $route ? $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => $xref]) : PersonRepository::named($this->entityManager->getRepository(Person::class), $xref);
        if (null === $record) {
            throw new NotFoundHttpException('Nobody has this id.');
        }
        // A tree stored before uids is given them by the first address naming one of its rows
        if ($xref === $record->getUid()) {
            $this->uidBackfill->run();
            $this->entityManager->refresh($record);
        }

        $response = new RedirectResponse($this->urlGenerator->generate($route, ['uid' => $record->getUid()] + $parameters + $request->query->all()));
        $response->headers->set('Cache-Control', 'no-store');
        $event->setResponse($response);
    }
}
