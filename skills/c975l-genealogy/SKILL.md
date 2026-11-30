---
name: c975l-genealogy
description: "Use this skill when working with a family tree in a Symfony application built on the c975L ecosystem with c975l/genealogy-bundle. Covers the GEDCOM imported as a read-only copy (people, families, events, places, media and their transcriptions), records kept under the id of the genealogy software, the import from the back office or the console, and what the bundle never reads (header, submitter). Triggers on: genealogy, person sheet, my family, genealogy_person, genealogy_my_family, genealogy_surnames, genealogy_surname, genealogy_places, genealogy_place, SurnameIndex, PlaceDirectory, surname index, places map, FamilyCircle, Account, AccountRepository, findXrefOf, TreeCacheInvalidator, genealogy_date, genealogy_years, InvalidGedcomException, AnselGedcomException, GedcomRedactor, ImportBusyException, GenealogyDemoFixtureProvider, demo tree, ancestor wheel, WheelPdf, genealogy_chart_wheel, family tree, GEDCOM, .ged, Gramps, import a tree, GedcomParser, GedcomNode, GedcomDate, GedcomImporter, RecordMapper, ImportReport, GedcomStore, c975l:genealogy:import, Person, Family, Event, Place, Media, ImportLog, xref, I0001, getFather, getMother, parentFamily, transcription, genealogy-media-root, Sex."
---

# c975L GenealogyBundle

> A family tree on the c975L core — the GEDCOM exported by the genealogy software imported as people, families, events, places and media. The tree itself stays in the genealogy software.

**Package:** `c975l/genealogy-bundle` · **Namespace:** `c975L\GenealogyBundle\` · **Translation domain:** `genealogy` (narrations in `genealogy_narration`)

**Key source paths** (relative to the package root):
`src/Gedcom/`, `src/Entity/`, `src/Enum/`, `src/Repository/`, `src/Service/`, `src/Command/`, `src/Controller/`, `src/Chart/`, `src/Management/`, `config/services.yaml`, `config/configs.json`

**Related documentation:** this package's `README.md` is the reference. The ecosystem's rules (configuration, management contributions, accounts) live in `c975l/core-bundle`.

**Related skills:** `c975l-management` in `c975l/core-bundle`.

## What the genealogy software does, what the bundle does

- The tree is edited in the genealogy software (Gramps or any other writing GEDCOM 5.5.1), never on the site: the database is a read-only copy of the last GEDCOM imported.
- An import goes through `GedcomStore::replace()`, from the back office screen (`GedcomController`) or the console:

```bash
php bin/console c975l:genealogy:import path/to/tree.ged
```

- `GedcomImporter::import()` skips a file identical to the last one (its sha256 is in `ImportLog`), unless forced, and throws `InvalidGedcomException` for a file that is no GEDCOM or holds nobody; `GedcomStore::replace()` throws `ImportBusyException` while another import runs. Never catch them to import anyway: an empty tree would remove every person.

## Rules an agent must keep

- Point to a person by its id in the genealogy software (`Person::getXref()`, "I0001"), never by the database id; an id tells case apart (a new xref column takes `Person::XREF_COLLATION`) and a route reading one takes `Person::XREF_REQUIREMENT`: a record is updated under that id at each import, a person removed from the file is removed from the database, and the database id of a person deleted then added again changes.
- Never write to `Person`, `Family`, `Event`, `Place` or `Media` outside the importer: the next import overwrites it. A correction goes into the genealogy software, then a new GEDCOM.
- Never read the GEDCOM header or submitter: `GedcomParser` leaves `HEAD`, `SUBM`, `SUBN` and `TRLR` out. An event's address is `Event::getAddress()` (street and postcode, or the lines of an unstructured `ADDR`), its city and country becoming its place when no `PLAC` names one; it is shown to members only and stays out of the Topola copy (`GedcomRedactor`). Raise `RecordMapper::VERSION` whenever the mapper reads more, so that the same file is imported anew.
- A transcription of a scanned record is the note of its media in the genealogy software (`Media::getNote()`), never a text file beside the scan.
- A media path is kept from the folder named by `genealogy-media-root` on (`Media::getPath()`, "Photos/a.jpg"), never as the absolute path of the computer the GEDCOM was written on.
- Events are kept in the order the genealogy software wrote them (`Event::getPosition()`); their date is kept as written (`Event::getDateRaw()`) and read by `GedcomDate::parse()` into a sortable key, a qualifier (about, before, between...) and its parts.
- A member's pages are `genealogy_person` (`/personne/{xref}`) and `genealogy_my_family` (`/ma-famille`), behind `ROLE_USER`. Who a member is in the tree is an `Account` (the account's id, the person's xref), which the member picks on « Who are you? » or with « Tie my account to this sheet » on any sheet (`genealogy_claim`), or an administrator sets on the back office: read it with `AccountRepository::findXrefOf()`, never add a column to the site's `User`. A page reading the tree alone is cached under `TreeCacheInvalidator::CACHE_TAG`; one depending on the member or on today never is.
- Dates are written with the `genealogy_date` filter (the reader's language, the qualifier and the closing year of a range), life spans with `genealogy_years`.
- The ancestor wheel is a PDF the bundle draws itself (`WheelPdf`), served to members (`ROLE_USER`) by `genealogy_chart_wheel` (`/roue/{xref}`, one poster) and `genealogy_chart_wheel_sheets` (`/roue/{xref}/a4`, A4 sheets with an assembly plan): never add a PDF library for it, and keep its texts within Latin-1.
- A media file is read through `MediaFiles::resolve()` (under `genealogy-media-folder`, never a path joined by hand) and served by `genealogy_media_file` (`/document/{path}`, `ROLE_USER`); its thumbnail comes from `ThumbnailStore::get()`, shown with `genealogy_thumbnail_url()`, a signed address valid two hours: never put it inside a fragment cached until the next import.
- A person's book is `genealogy_book` (`/livre/{xref}`): `BookBuilder` renders the HTML, `BookStore` keeps the PDF under the fingerprint of that HTML and draws it through UiBundle's `PdfGeneratorInterface`. Never put today's date or anything depending on the reader in the book's HTML, which would draw it again at each request; a sentence of the book goes into `genealogy_book+intl-icu` with the person's `sex`, never into the template.
- A fact (`Fact`) points to its person by `xref`, never by the database id of a `Person`; read the facts through `FactFinder` (`of()`, `ofAncestors()`), and offer them to a page through the `genealogy.facts` and `genealogy.facts_latest` collection sources, never by a query in a template. Its content is private: only `genealogy.facts_latest` (the date alone) may go on a public page.
- The surnames come from `SurnameIndex`, the places and their events from `PlaceDirectory`, shown on UiBundle's map (`@c975LUi/components/Map/Map.html.twig`), never a map library of the bundle's own.
- The people are searched with `PersonSearch`, the calendar is `TreeCalendar` behind `genealogy-calendar-token`, Topola reads `GedcomStore::getPublicPath()`, the copy `GedcomRedactor` writes without submitter nor contact details, never `getPath()`, through the signed `genealogy_topola_gedcom`: keep `/gedcom` out of the members-only paths, the signature being its guard.
- A news (`NewsItem`) is read through `NewsFinder` and offered to a page through the `genealogy.news` collection source; `GedcomImporter` writes one only when an import adds people or media, so never add another for the same import.
- The members' home page is composed in the back office: the `genealogy_search` block and the members' pages offered by `LinkableRouteProvider` as targets of cards and menu links, never a template of the site.
- The MCP tools (`GenealogyMcpProvider`, `FactMcpProvider`, `NewsMcpProvider`) read the tree and write only the ties, the facts and the news, behind the role of their screen (`McpGuard::role()`); a tool never writes `Person`, `Family`, `Event`, `Place` nor `Media`.
- Test with a synthetic GEDCOM (`tests/Fixtures/tree.ged`), never a real family's file: the bundle is public. The demo (`GenealogyDemoFixtureProvider`) reads the fictional `config/demo/tree.ged` the same way.
