<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Gedcom;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Fact;
use c975L\GenealogyBundle\Entity\Family;
use c975L\GenealogyBundle\Entity\Media;
use c975L\GenealogyBundle\Entity\NewsItem;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Entity\Place;
use c975L\GenealogyBundle\Entity\Source;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Gedcom\InvalidGedcomException;
use c975L\GenealogyBundle\Tests\Fixtures\KinshipTreeTrait;
use c975L\GenealogyBundle\Tests\Fixtures\TestEntityManager;
use c975L\GenealogyBundle\Tests\Fixtures\TestImporter;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class GedcomImporterTest extends TestCase
{
    use KinshipTreeTrait;

    private EntityManager $entityManager;

    private GedcomImporter $importer;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create();
        $this->importer = $this->importer($this->entityManager);
    }

    private function fixture(): string
    {
        return \dirname(__DIR__) . '/Fixtures/tree.ged';
    }

    private function person(string $xref): ?Person
    {
        return $this->entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]);
    }

    public function testPeopleAreImportedWithTheirFamilies(): void
    {
        $report = $this->importer->import($this->fixture());
        $this->entityManager->clear();

        $this->assertSame(['people' => 4, 'families' => 2, 'media' => 2, 'sources' => 2, 'places' => 2], $report->counts);
        $john = $this->person('I0001');
        $this->assertSame('John Paul', $john?->getGivenNames());
        $this->assertSame('SAMPLE', $john->getSurname());
        $this->assertSame(Sex::Male, $john->getSex());
        $this->assertSame(1970, $john->getBirthYear());
        $this->assertFalse($john->isDeceased());
        $this->assertSame('Peter SAMPLE', $john->getFather()?->getFullName());
        $this->assertNull($john->getMother());
        $this->assertSame(["Went abroad in 1994, writing home every week.\nSecond line, mail: john@example.com"], $john->getNotes());

        // A death known without its date still makes a person deceased
        $this->assertTrue($this->person('I0004')?->isDeceased());
        $this->assertNull($this->person('I0004')->getDeathYear());

        $family = $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F0001']);
        $this->assertSame('Mary EXAMPLE', $family?->getSpouseOf($john)?->getFullName());
        $this->assertSame(['Lucy SAMPLE'], array_map(static fn (Person $child): string => $child->getFullName(), $family->getChildren()->toArray()));
        $this->assertSame('2005-10-22', $family->getEvent('DIV')?->getDateSort());
    }

    // Events keep their kind, date, place and value, in the order of the file
    public function testEventsAndPlaces(): void
    {
        $this->importer->import($this->fixture());
        $this->entityManager->clear();

        $john = $this->person('I0001');
        $this->assertSame(['BIRT', 'OCCU', 'RESI', 'EVEN', '_MILT'], array_map(static fn ($event): string => $event->getKind(), $john?->getEvents()->toArray() ?? []));
        $this->assertSame('Engineer', $john->getEvent('OCCU')?->getValue());
        // A custom event named by its TYPE, apart from its words
        $this->assertSame('Award', $john->getEvent('EVEN')?->getType());
        $this->assertNull($john->getEvent('EVEN')->getValue());
        $this->assertSame('Navy, sailor', $john->getEvent('_MILT')?->getValue());
        // A caption the software writes in TYPE is no value, and a residence keeps its place and its address, read from ADDR
        $this->assertNull($john->getEvent('BIRT')?->getValue());
        $this->assertNull($john->getEvent('RESI')?->getValue());
        $this->assertSame('2 private street', $john->getEvent('RESI')?->getAddress());
        $birth = $john->getEvent('BIRT');
        $this->assertSame('Town-A', $birth?->getPlace()?->getShortName());
        $this->assertSame(48.5, $birth->getPlace()->getLatitude());
        $this->assertSame(-1.25, $birth->getPlace()->getLongitude());
        $this->assertSame($birth->getPlace()->getId(), $john->getEvent('RESI')?->getPlace()?->getId());
        $this->assertSame('about', $this->person('I0002')?->getEvent('BIRT')?->getQualifier());

        // The dates of the life kept on the sheet as far as they are known, qualifier and closing year included
        $this->assertSame('1970-01-31', $john->getBirthDate());
        $this->assertNull($john->getDeathDate());
        $this->assertSame('about 1972', $this->person('I0002')->getBirthDate());
        $this->assertSame('between 1999 2000', $this->person('I0003')?->getBirthDate());
    }

    // The notes on the events of a person and of a union, inline or shared, and the other names, each kept, then gone with the file
    public function testEventNotesAndOtherNames(): void
    {
        $tree = "0 HEAD\n0 @I1@ INDI\n1 NAME Anna /Item/\n%s1 BIRT\n2 DATE 1901\n%s0 @F1@ FAM\n1 WIFE @I1@\n1 MARR\n%s0 @N1@ NOTE Shared words\n0 TRLR\n";
        $import = function (string ...$parts) use ($tree): ?Person {
            $path = $this->temporary(sprintf($tree, ...$parts));
            $this->importer->import($path);
            unlink($path);
            $this->entityManager->clear();

            return $this->person('I1');
        };

        $person = $import("1 NAME Annie /Other/\n2 TYPE aka\n", "2 NOTE First words\n2 NOTE @N1@\n", "2 NOTE At noon\n");
        $this->assertSame(['First words', 'Shared words'], $person?->getEvent('BIRT')?->getNotes());
        $this->assertSame(['At noon'], $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F1'])?->getEvent('MARR')?->getNotes());
        $this->assertSame([], $person->getNotes());
        $this->assertSame([['type' => 'aka', 'givenNames' => 'Annie', 'surname' => 'Other']], $person->getOtherNames());
        $this->assertSame('Anna ITEM', $person->getFullName());

        $person = $import('', '', '');
        $this->assertSame([], $person?->getEvent('BIRT')?->getNotes());
        $this->assertSame([], $person->getOtherNames());
    }

    // A media path is kept from the media folder on, its note being the transcription
    public function testMedia(): void
    {
        $this->importer->import($this->fixture());
        $this->entityManager->clear();

        $media = $this->person('I0001')?->getMedia()->first();
        $this->assertInstanceOf(Media::class, $media);
        $this->assertSame('Records/Sample-Birth.jpg', $media->getPath());
        $this->assertSame('jpg', $media->getExtension());
        $this->assertSame('Birth record', $media->getTitle());
        $this->assertSame('The year nineteen seventy, the thirty-first of January...', $media->getNote());
    }

    // The same file twice changes nothing, unless forced
    public function testAnIdenticalFileIsSkipped(): void
    {
        $this->importer->import($this->fixture());

        $this->assertTrue($this->importer->import($this->fixture())->unchanged);
        $this->assertFalse($this->importer->import($this->fixture(), true)->unchanged);
    }

    // A record the file no longer holds is removed, the others keeping their row and so whatever points to them
    public function testARemovedPersonIsDeletedAndTheOthersKeepTheirRow(): void
    {
        $this->importer->import($this->fixture());
        $id = $this->person('I0001')?->getId();
        $path = tempnam(sys_get_temp_dir(), 'ged');
        file_put_contents($path, (string) preg_replace('/0 @I0003@ INDI.*?(?=0 @I0004@)/s', '', (string) file_get_contents($this->fixture())));

        $report = $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $this->assertSame(1, $report->removed);
        $this->assertNull($this->person('I0003'));
        $this->assertSame($id, $this->person('I0001')?->getId());
        $this->assertCount(2, $this->entityManager->getRepository(Place::class)->findAll());
    }

    // An import writes no news, the history of the tree telling what it brought
    public function testAnImportWritesNoNews(): void
    {
        $this->importer->import($this->fixture());

        $this->assertSame([], $this->entityManager->getRepository(NewsItem::class)->findAll());
    }

    // A file holding nobody is refused before anything is touched, rather than removing the whole tree
    public function testAFileHoldingNobodyRemovesNothing(): void
    {
        $this->importer->import($this->fixture());
        $path = $this->temporary("0 HEAD\n0 TRLR\n");

        try {
            $this->importer->import($path);
            $this->fail('An empty tree was imported.');
        } catch (InvalidGedcomException) {
        } finally {
            unlink($path);
        }

        $this->entityManager->clear();
        $this->assertCount(4, $this->entityManager->getRepository(Person::class)->findAll());
    }

    // Places differing only by case or accents are one, as the database compares them, and a place nobody uses any more is removed
    public function testPlacesAreKeyedWithoutCaseNorAccentsAndUnusedOnesRemoved(): void
    {
        $path = $this->temporary("0 HEAD\n0 @I1@ INDI\n1 BIRT\n2 PLAC Évian\n1 DEAT\n2 PLAC EVIAN\n0 @I2@ INDI\n1 BIRT\n2 PLAC Thonon\n");
        $report = $this->importer->import($path);
        $this->assertSame(2, $report->counts['places']);

        file_put_contents($path, "0 HEAD\n0 @I1@ INDI\n1 BIRT\n2 PLAC evian\n0 @I2@ INDI\n");
        $report = $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $this->assertSame(1, $report->counts['places']);
        $this->assertSame(1, $report->removed);
        $this->assertSame(['Évian'], array_map(static fn (Place $place): string => $place->getName(), $this->entityManager->getRepository(Place::class)->findAll()));
    }

    // An address whose city is told apart gives its street and postcode, and its city and country as the place when no PLAC names one; one written as lines only is kept on one line
    public function testAnAddressGivesItsStreetAndItsCity(): void
    {
        $path = $this->temporary("0 HEAD\n0 @I1@ INDI\n1 RESI\n2 ADDR 1 Main street\n3 CONT Town-C\n3 ADR1 1 Main street\n3 CITY Town-C\n3 POST 00001\n3 CTRY Country\n1 EVEN\n2 ADDR 2 Side street\n3 CONT Town-D\n");
        $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $residence = $this->person('I1')?->getEvent('RESI');
        $this->assertSame('1 Main street, 00001', $residence?->getAddress());
        $this->assertSame('Town-C, Country', $residence->getPlace()?->getName());
        $event = $this->person('I1')?->getEvent('EVEN');
        $this->assertSame('2 Side street, Town-D', $event?->getAddress());
        $this->assertNull($event->getPlace());
    }

    // Ids differing only by case are two people, as in the file
    public function testIdsTellCaseApart(): void
    {
        $path = $this->temporary("0 HEAD\n0 @I1@ INDI\n1 NAME Item /One/\n0 @i1@ INDI\n1 NAME Item /Two/\n");
        $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $this->assertSame('One', $this->person('I1')?->getSurname());
        $this->assertSame('Two', $this->person('i1')?->getSurname());

        // MariaDB compares as the file does on every column holding an id of the tree
        foreach ([Person::class => 'xref', Family::class => 'xref', Media::class => 'xref', Account::class => 'uid', Fact::class => 'uid'] as $class => $field) {
            $this->assertSame(Person::XREF_COLLATION, $this->entityManager->getClassMetadata($class)->getFieldMapping($field)->options['collation'] ?? null, $class);
        }
    }

    // The same file read with another media folder is imported again, its paths changing
    public function testAnotherMediaRootImportsAgain(): void
    {
        $this->importer->import($this->fixture());
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('Other');

        $this->assertFalse(TestImporter::create($this->entityManager, $configService)->import($this->fixture())->unchanged);
    }

    // A surname written only between slashes is kept when GIVN alone is given, and the other way round
    public function testEachPartOfTheNameHasItsOwnSource(): void
    {
        $path = $this->temporary("0 HEAD\n0 @I1@ INDI\n1 NAME Item /One/\n2 GIVN Item-1\n0 @I2@ INDI\n1 NAME Item /Two/\n2 SURN Item-2\n");
        $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $this->assertSame(['Item-1', 'One'], [$this->person('I1')?->getGivenNames(), $this->person('I1')?->getSurname()]);
        $this->assertSame(['Item', 'Item-2'], [$this->person('I2')?->getGivenNames(), $this->person('I2')?->getSurname()]);
    }

    // The coordinates of a place follow the file: a MAP corrected is taken, one removed clears them
    public function testCoordinatesFollowTheFile(): void
    {
        $path = $this->temporary("0 HEAD\n0 @I1@ INDI\n1 BIRT\n2 PLAC Town-A\n3 MAP\n4 LATI N1.5\n4 LONG E2.5\n");
        $this->importer->import($path);
        file_put_contents($path, "0 HEAD\n0 @I1@ INDI\n1 BIRT\n2 PLAC Town-A\n3 MAP\n4 LATI S3.5\n4 LONG W4.5\n1 DEAT\n2 PLAC Town-A\n3 MAP\n4 LATI N9\n4 LONG E9\n");
        $this->importer->import($path);
        $this->entityManager->clear();
        $place = $this->entityManager->getRepository(Place::class)->findOneBy(['name' => 'Town-A']);
        $this->assertSame([-3.5, -4.5], [$place?->getLatitude(), $place?->getLongitude()]);

        file_put_contents($path, "0 HEAD\n0 @I1@ INDI\n1 BIRT\n2 PLAC Town-A\n");
        $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();
        $place = $this->entityManager->getRepository(Place::class)->findOneBy(['name' => 'Town-A']);
        $this->assertSame([null, null], [$place?->getLatitude(), $place?->getLongitude()]);
    }

    private function temporary(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ged');
        file_put_contents($path, $content);

        return $path;
    }

    // Every scan of a citation is kept, the first as its media and the others apart, each once
    public function testACitationCarryingSeveralMedia(): void
    {
        $path = $this->temporary(str_replace("3 OBJE @O0002@\n", "3 OBJE @O0002@\n3 OBJE @O0001@\n3 OBJE @O0002@\n", (string) file_get_contents($this->fixture())));
        $this->importer->import($path);
        unlink($path);
        $this->entityManager->clear();

        $citation = $this->person('I0001')?->getEvent('BIRT')?->getCitations()[0] ?? [];
        $this->assertSame('O0002', $citation['media'] ?? null);
        $this->assertSame(['O0001'], $citation['otherMedia'] ?? null);
    }

    // The sources and what cites them, the scan of a cited record among the person's media, the links kept to http(s) and the associations by id
    public function testSourcesCitationsLinksAndAssociations(): void
    {
        $this->importer->import($this->fixture());
        $this->entityManager->clear();

        $register = $this->entityManager->getRepository(Source::class)->findOneBy(['xref' => 'S0001']);
        $this->assertSame('https://example.com/register/1', $register?->getTitle());
        $parish = $this->entityManager->getRepository(Source::class)->findOneBy(['xref' => 'S0002']);
        $this->assertSame('Town-A archives', $parish?->getPublication());

        $john = $this->person('I0001');
        $this->assertSame([['source' => 'S0002', 'page' => 'p. 12', 'note' => 'Read in the register', 'quality' => null, 'scan' => false, 'media' => null]], $john?->getCitations());
        $this->assertSame([['source' => 'S0001', 'page' => 'Birth record no. 1', 'note' => null, 'quality' => null, 'scan' => true, 'media' => 'O0002']], $john->getEvent('BIRT')?->getCitations());
        $this->assertSame([], $john->getEvent('OCCU')?->getCitations());
        $this->assertSame(['https://example.com/john'], $john->getLinks());
        $this->assertSame([['xref' => 'I0004', 'relation' => 'Godfather']], $john->getAssociations());
        $this->assertSame(['Records/Sample-Birth.jpg', 'Records/Sample-Birth-Copy.jpg'], array_map(static fn ($media): string => $media->getPath(), $john->getMedia()->toArray()));
        $family = $this->entityManager->getRepository(Family::class)->findOneBy(['xref' => 'F0001']);
        $this->assertSame('Marriage register', $family?->getCitations()[0]['page'] ?? null);
        $this->assertSame([], $this->person('I0002')?->getLinks());
    }
}
