<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Media\ThumbnailStore;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use c975L\UiBundle\Model\QrCodeOptions;
use c975L\UiBundle\Service\QrCodeGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

// The cover sheet of a person, to slip in front of their papers: who they are, their family, the records held and those still missing, each leading to its page on the site, the address of their sheet as a QR code. Opens their book and is a PDF of its own, kept by ChartStore
class CoverSheet
{
    public function __construct(
        private readonly PersonRecords $personRecords,
        private readonly ThumbnailStore $thumbnailStore,
        private readonly QrCodeGenerator $qrCodeGenerator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Environment $twig,
        private readonly PdfGeneratorInterface $pdfGenerator,
    ) {
    }

    // The sheet as an A4 PDF
    public function pdf(Person $person, FamilyTree $tree): string
    {
        return $this->pdfGenerator->renderHtml($this->html($person, $tree), ['paper' => 'A4']);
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
        $url = $this->urlGenerator->generate('genealogy_person', ['xref' => $person->getXref()], UrlGeneratorInterface::ABSOLUTE_URL);

        // Drawn without the cache, a tree of thousands of people leaving an entry for each otherwise
        $qrCode = $this->qrCodeGenerator->generate($url, new QrCodeOptions(size: 300, margin: 0), [], false);

        return [
            'person' => $person,
            'url' => $url,
            'qrCode' => self::inline($qrCode->mimeType, $qrCode->content),
            'portrait' => $this->portrait($records['photos']),
            'unions' => self::unions($person, $tree),
            'trades' => self::trades($person),
            ...$records,
        ];
    }

    // The photo named a portrait and showing nobody else, inlined, null when there is none
    /** @param list<array<string, mixed>> $photos */
    private function portrait(array $photos): ?string
    {
        $portrait = array_find($photos, static fn (array $photo): bool => [] === $photo['people'] && str_contains(mb_strtolower($photo['title']), 'portrait'));
        $thumbnail = null !== $portrait ? $this->thumbnailStore->get($portrait['paths'][0], ThumbnailStore::FOR_BOOK) : null;

        return null !== $thumbnail ? self::inline('image/jpeg', (string) file_get_contents($thumbnail)) : null;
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

    private static function inline(string $mimeType, string $content): string
    {
        return 'data:' . $mimeType . ';base64,' . base64_encode($content);
    }
}
