<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// Application charts added to the bundle's, drawn, dated and purged by ChartStore, listed, zipped and read by agents
#[AutoconfigureTag(self::TAG)]
interface PersonChartProviderInterface
{
    public const string TAG = 'c975l.genealogy.person_chart';

    // The charts this provider draws
    /** @return list<PersonChart> */
    public function charts(): array;

    // The PDF of a chart of a person, drawn when missing if asked to; null when nobody has this uid, or when it is not drawn yet and was not to be
    public function path(string $kind, string $uid, bool $draw): ?string;

    // Removes what it drew before the last import, at the start of a whole preparation
    public function purge(): void;
}
