<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Chart;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Link\DocumentUrlProviderInterface;
use c975L\GenealogyBundle\Link\PersonQrCode;
use c975L\GenealogyBundle\Link\PersonUrlProviderInterface;
use c975L\GenealogyBundle\Service\AncestorImplexes;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Twig\Environment;

// How far the ancestors of a person fold onto themselves as an A4 PDF, kept by ChartStore: the curve, the table of the generations and the ancestors holding several Sosa numbers, each leading to their sheet on the site, that of the person as a QR code
class AncestorImplexesPdf
{
    public function __construct(
        private readonly Environment $twig,
        private readonly PdfGeneratorInterface $pdfGenerator,
        private readonly DocumentName $documentName,
        private readonly PdfFooter $pdfFooter,
        private readonly PersonUrlProviderInterface $personUrlProvider,
        private readonly PersonQrCode $personQrCode,
        private readonly ?DocumentUrlProviderInterface $documentUrlProvider = null,
    ) {
    }

    // The PDF of a person read in a tree whose parents are loaded, its curve inlined as a picture, its footer naming the file and numbering the pages
    public function pdf(Person $person): string
    {
        return $this->pdfGenerator->renderHtml($this->html($person), [
            'paper' => 'A4',
            'footer' => $this->pdfFooter->text($this->documentName->of(ChartStore::IMPLEXES, $person), '{page}', '{pages}'),
        ]);
    }

    // The HTML the PDF is drawn from
    public function html(Person $person): string
    {
        $implexes = AncestorImplexes::count(AncestorTree::of($person)->people);
        $curve = $this->twig->render('@c975LGenealogy/lineage/_implex_curve.svg.twig', ['curve' => ImplexCurve::of($implexes['generations'], 960, 380)]);

        return $this->twig->render('@c975LGenealogy/lineage/ancestor_implexes.html.twig', [
            'person' => $person,
            'qrCode' => $this->personQrCode->dataUri($this->documentUrlProvider?->of(ChartStore::IMPLEXES, $person) ?? $this->personUrlProvider->url($person)),
            'implexes' => $implexes,
            'curve' => 'data:image/svg+xml;base64,' . base64_encode($curve),
        ]);
    }
}
