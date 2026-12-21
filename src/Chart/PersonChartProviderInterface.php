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

// The charts an application adds to those the bundle draws for a person: ChartStore draws them ahead after an import, dates them and purges them, the sheet lists them with their preview, the zip gathers them and the agents read their addresses
#[AutoconfigureTag(self::TAG)]
interface PersonChartProviderInterface
{
    public const string TAG = 'c975l.genealogy.person_chart';

    // The charts this provider draws
    /** @return list<PersonChart> */
    public function charts(): array;

    // The PDF of a chart of a person, drawn when missing if asked to; null when nobody has this uid, or when it is not drawn yet and was not to be
    public function path(string $kind, string $uid, bool $draw): ?string;

    // What the preview of a listed chart is drawn from: a fingerprint changing with what it shows, and its PDF, read only when the preview is drawn; null when there is none
    /** @return array{fingerprint: string, pdf: \Closure(): string}|null */
    public function preview(string $kind, string $uid): ?array;

    // Removes what it drew before the last import, at the start of a whole preparation
    public function purge(): void;
}
