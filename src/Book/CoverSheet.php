<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Chart\ChartStore;
use c975L\GenealogyBundle\Chart\DocumentName;
use c975L\GenealogyBundle\Chart\PdfFooter;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\DocumentUrlProviderInterface;
use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Twig\Environment;

// The cover sheet of a person, to slip in front of their papers: who they are, their family, the records held and those still missing, each leading to its page on the site, the address of their sheet as a QR code, given by PersonUrlProviderInterface. Opens their book and is a PDF of its own, kept by ChartStore
class CoverSheet
{
    public function __construct(
        private readonly PersonRecords $personRecords,
        private readonly PersonQrCode $personQrCode,
        private readonly PersonUrlProviderInterface $personUrlProvider,
        private readonly Environment $twig,
        private readonly PdfGeneratorInterface $pdfGenerator,
        private readonly DocumentName $documentName,
        private readonly PdfFooter $pdfFooter,
        private readonly ?DocumentUrlProviderInterface $documentUrlProvider = null,
    ) {
    }

    // The sheet as an A4 PDF, its footer naming the file
    public function pdf(Person $person, FamilyTree $tree): string
    {
        return $this->pdfGenerator->renderHtml($this->html($person, $tree), [
            'paper' => 'A4',
            'footer' => $this->pdfFooter->text($this->documentName->of(ChartStore::COVER_SHEET, $person), '{page}', '{pages}'),
        ]);
    }

    // The HTML the PDF is drawn from
    public function html(Person $person, FamilyTree $tree): string
    {
        return $this->twig->render('@c975LGenealogy/book/cover_sheet.html.twig', ['sheet' => $this->context($person, $tree)]);
    }

    // What the sheet shows, on its own as in the book
    /** @return array<string, mixed> */
    public function context(Person $person, FamilyTree $tree): array
    {
        $records = $this->personRecords->of($person, $tree);
        $url = $this->personUrlProvider->url($person);

        return [
            'person' => $person,
            'url' => $url,
            'qrCode' => $this->personQrCode->dataUri($this->documentUrlProvider?->of(ChartStore::COVER_SHEET, $person) ?? $url),
            'unions' => self::unions($person, $tree),
            'trades' => self::trades($person),
            ...$records,
        ];
    }

    // The unions in the order of their marriages, those without a date last
    /** @return list<array{spouse: ?Person, family: Family}> */
    private static function unions(Person $person, FamilyTree $tree): array
    {
        $unions = $tree->unions($person);
        usort($unions, static fn (array $one, array $other): int => ($one['family']->getEvent('MARR')?->getDateSort() ?? '9999') <=> ($other['family']->getEvent('MARR')?->getDateSort() ?? '9999'));

        return $unions;
    }

    // The trades of a life, each once whatever its capitals
    /** @return list<string> */
    private static function trades(Person $person): array
    {
        $trades = [];
        foreach ($person->getEvents() as $event) {
            $trade = trim((string) $event->getValue());
            if ('OCCU' === $event->getKind() && '' !== $trade) {
                $trades[mb_strtolower($trade)] ??= $trade;
            }
        }

        return array_values($trades);
    }
}
