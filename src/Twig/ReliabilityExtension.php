<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Twig;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Service\AncestorReliability;
use Twig\Attribute\AsTwigFunction;

// The reliability of the ancestors read from the template, inside its cached fragment: the whole tree is read only when the fragment is drawn again
class ReliabilityExtension
{
    public function __construct(
        private readonly AncestorReliability $ancestorReliability,
    ) {
    }

    /** @return array{person: Person, generations: list<array{generation: int, possible: int, known: int, proven: int, ancestors: list<array{number: int, person: Person, level: string}>}>, issues: list<array{number: int, person: Person, issue: string, parameters: array<string, int>}>}|null */
    #[AsTwigFunction('genealogy_reliability')]
    public function reliability(string $xref): ?array
    {
        return $this->ancestorReliability->of($xref);
    }
}
