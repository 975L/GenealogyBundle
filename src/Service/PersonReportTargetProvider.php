<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Service;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Repository\PersonRepository;
use c975L\UiBundle\Contract\ReportTargetProviderInterface;
use c975L\UiBundle\Model\ReportTarget;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use function Symfony\Component\Translation\t;

// Offers the sheets of the tree to visitors' reports, a member telling a wrong date or a mixed-up relative: a sheet only members read is reported on by members only, the report page naming the person
class PersonReportTargetProvider implements ReportTargetProviderInterface
{
    public const string TYPE = 'person';

    public function __construct(
        private readonly PersonRepository $personRepository,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    // The one kind, under the word the settings screen and the agents list it by
    public function getReportTypes(): array
    {
        return [self::TYPE => t('label.genealogy_report_person', [], 'genealogy')];
    }

    // Open at once, the sheets being read by members alone, an administrator closing it on the report settings
    public function isReportedByDefault(string $type): bool
    {
        return true;
    }

    // A sheet as a whole, named with its id which tells two namesakes apart, and null for a visitor who may not read it or a person the tree no longer holds
    public function resolveReportTarget(string $type, string $key, int $step = 0): ?ReportTarget
    {
        if (self::TYPE !== $type || 0 !== $step || !$this->authorizationChecker->isGranted('ROLE_USER')) {
            return null;
        }

        $person = $this->personRepository->findOneByUidOrXref($key);

        return $person instanceof Person ? new ReportTarget(
            sprintf('%s (%s)', $person->getFullName(), $person->getReference()),
            $this->urlGenerator->generate('genealogy_person', ['uid' => $person->getUid()]),
        ) : null;
    }
}
