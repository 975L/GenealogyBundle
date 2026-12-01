<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Service;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Service\PlaceDirectory;
use c975L\GenealogyBundle\Service\SurnameIndex;
use c975L\GenealogyBundle\Tests\Book\BookTestCase;
use c975L\GenealogyBundle\Tests\Fixtures\TestTwig;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

// The surnames by their first letter and the people bearing one, the places with their events, and their pages rendered
#[RequiresPhpExtension('pdo_sqlite')]
class DirectoryTest extends BookTestCase
{
    public function testTheSurnames(): void
    {
        $index = new SurnameIndex($this->entityManager);
        $letters = $index->letters();

        $this->assertSame(['B', 'F', 'G', 'M', 'P', 'R'], array_keys($letters));
        $this->assertContains(['surname' => 'MARTIN', 'count' => 7], $letters['M']);
        $this->assertSame('Émile', $index->people('MARTIN')[0]->getGivenNames());
        $this->assertSame([], $index->people('NOBODY'));

        $html = TestTwig::create()->render('@c975LGenealogy/directory/surnames.html.twig', ['letters' => $letters]);
        $this->assertStringContainsString('href="/genealogy_surname/MARTIN"', $html);
        $this->assertStringContainsString('id="lettre-M"', $html);
        $this->assertStringContainsString('Personnes trouvées (7)', TestTwig::create()->render('@c975LGenealogy/directory/surname.html.twig', ['surname' => 'MARTIN', 'people' => $index->people('MARTIN')]));
    }

    public function testThePlaces(): void
    {
        $directory = new PlaceDirectory($this->entityManager);
        $places = $directory->all();
        $grenoble = array_values(array_filter($places, static fn (array $item): bool => 'Grenoble, France' === $item['place']->getName()))[0] ?? null;
        $this->assertNotNull($grenoble);
        $this->assertGreaterThan(1, $grenoble['events']);
        $this->assertSame($places, array_values($places));

        $events = $directory->events($grenoble['place']);
        $years = array_values(array_filter(array_map(static fn (Event $event): ?int => $event->getYear(), $events)));
        $this->assertSame($this->sorted($years), $years);

        $twig = TestTwig::create();
        $this->assertStringContainsString('Grenoble, France', $twig->render('@c975LGenealogy/directory/places.html.twig', ['places' => $places, 'letters' => PlaceDirectory::letters($places)]));
        $html = $twig->render('@c975LGenealogy/directory/place.html.twig', ['place' => $grenoble['place'], 'events' => $events]);
        $this->assertStringContainsString('href="/genealogy_person/', $html);
        $this->assertStringContainsString('ui-map', $html);
    }

    public function testAPlaceWithoutCoordinatesHasNoMap(): void
    {
        $html = TestTwig::create()->render('@c975LGenealogy/directory/place.html.twig', ['place' => new Place('Nowhere'), 'events' => []]);

        $this->assertStringNotContainsString('ui-map', $html);
        $this->assertStringContainsString('Nowhere', $html);
    }

    /**
     * @param list<int> $years
     *
     * @return list<int>
     */
    private function sorted(array $years): array
    {
        sort($years);

        return $years;
    }
}
