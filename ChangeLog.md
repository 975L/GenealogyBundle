# Changelog

## v1.40.1

Dates to check read without loading the whole tree

- Checks of the tree: impossible dates found from the years alone, only the people they name being loaded (01/01/2027)

## v1.40.0

Interface in twelve more languages

- Interface in Greek, Romanian, Czech, Slovak, Hungarian, Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic, the spoken narrations staying in English, French and Spanish (01/01/2027)
- Dates "before", "after" or "about": written in figures in the languages declining the month after these words (01/01/2027)
- Missing source form: seeded in the same languages (01/01/2027)
- Family of a person: a union whose other parent is unknown no longer titled with a "with" announcing nobody (01/01/2027)

## v1.39.2

CI actions up to date

- CI actions bumped: setup-php 2.41.0, codeql-action v4.39.7 (01/01/2027)

## v1.39.1

Generations apart told for a cousin among the namesakes

- Namesakes on a sheet and MCP tool `genealogy_homonyms`: generations apart of a cousin told beside the kinship (31/12/2026)

## v1.39.0

Namesakes on a person's sheet

- Section « Namesakes » on a sheet: the people of the same surname sharing a given name, and the ancestors of the same first given name, each linked to their sheet and to their kinship (31/12/2026)
- MCP tool `genealogy_homonyms`: the namesakes of a person with their kinship (31/12/2026)

## v1.38.0

Interface in Danish and Polish

- Interface in Danish and Polish, the spoken narrations staying in English, French and Spanish (31/12/2026)
- Dates in Polish: month declined after the word before it, "przed grudniem 1922", "po grudniu 1922" (31/12/2026)
- Missing source form: seeded in Danish and Polish (31/12/2026)
- Kinship: a male ancestor no longer named by the feminine word in German, Italian, Portuguese, Swedish and Finnish (31/12/2026)
- Documents of a person: `downloads` and `notice` variables for an application to tell each PDF downloaded, up to date or older than the tree, and to show a line under the zip (31/12/2026)

## v1.37.1

Letters of every European language in the PDF charts

- PDF charts: DejaVu Sans embedded, cut down to the letters used, once a text holds a letter Helvetica lacks, such as those of Polish (31/12/2026)
- PDF charts: narrow spaces and non-breaking hyphens no longer printed as question marks (31/12/2026)
- Wheel on A4 sheets: the sheets printed with question marks told as changed (31/12/2026)
- `dompdf/dompdf` and `dompdf/php-font-lib` required (31/12/2026)

## v1.37.0

Interface in seven more languages

- Interface in Italian, German, Portuguese, Dutch, Swedish, Norwegian and Finnish, the spoken narrations staying in English, French and Spanish (31/12/2026)
- Missing record form: seeded in the ten languages (31/12/2026)
- Dates of the day: written in the order of each language, by the new `genealogy_day` filter (31/12/2026)

## v1.36.0

Implexes of the ancestors told by their couples of relatives

- Implexes PDF: the couples of ancestors already related, with their tie, common ancestors and lines, each name linked to its sheet, in place of the list of repeated ancestors (30/12/2026)
- `AncestorImplexes`: `unions`, the couples the implexes come from, also given by `genealogy_ancestor_implexes` over MCP (30/12/2026)
- `Kinship`: `ties()` and `blood()`, the ties by blood of two people, the closest first (30/12/2026)
- `ImportChecks`: the people of the pairs waiting for an answer read in one query (30/12/2026)

## v1.35.1

PDF of a person opened in a new tab

- Person page: the PDFs of the documents open in a new tab, the page staying open behind (30/12/2026)

## v1.35.0

Wheel on A4 sheets following a former print, only the changed ones redrawn

- Wheel on A4 sheets: angles and grid of a former print kept, given by an application through `WheelPrintProviderInterface` (30/12/2026)
- Wheel on A4 sheets: `WheelPdf::print()` and `changes()`, a PDF of the only sheets to print again, shown in red on the plan (30/12/2026)

## v1.34.3

Thumbnails and imports hardened against forged files

- Thumbnails: type of a picture read in its content, an SVG named as a photo no longer drawn (30/12/2026)
- GEDCOM import: file over 128 MB or nested deeper than 99 levels refused (30/12/2026)
- GEDCOM import: possible duplicates and people to check bounded, a forged file no longer blocking the import (30/12/2026)
- Charts: ancestors numbered bounded to 50,000, a forged tree no longer exhausting the server (30/12/2026)
- Charts: list of the charts of a person kept by their uid, an id of the file breaking its cache key (30/12/2026)
- Charts: id of a union made safe in the name of its drawing (30/12/2026)
- Configuration: folders of the medias and of the exports editable by a super administrator only (30/12/2026)
- License header on every source file (30/12/2026)
- Comments: shortened, one line each, in English (30/12/2026)

## v1.34.2

3d-force-graph 1.82.0

- 3d-force-graph 1.82.0 (29/12/2026)

## v1.34.1

Transcription of a shared record given to each of its scans

- Citation carrying several scans: its transcription and reference given to each of them, no longer to the first alone, from the next import on (29/12/2026)

## v1.34.0

Calendar giving the address of the sheets chosen by the application

- Calendar (`.ics`): address of each sheet given by `PersonUrlProviderInterface`, as on the PDFs (28/12/2026)
- [BC-Break] Constructor of `TreeCalendar` taking `PersonUrlProviderInterface` in place of `UrlGeneratorInterface`, for an application building it itself (28/12/2026)

## v1.33.3

CI no longer failing on an outage of Codacy

- CI: upload of the coverage to Codacy no longer blocking (26/12/2026)

## v1.33.2

Titles inside the sections aligned to the left

- Surnames, places, agenda and document: the titles inside a section start on the left, as those of the sheets (26/12/2026)

## v1.33.1

Events of a day behind the signs of the sheet

- Agenda, block of the day and « The same day » of a sheet: each event behind the sign of its family, the names with their dates and id, then the place and the years since on a line of its own (26/12/2026)
- Links to the sheets underlined and in bold in these lists (26/12/2026)
- Ancestor map: each generation folded on a line with its marker and its number of known ancestors, opened on demand (26/12/2026)
- Sheet and ancestor map: cached under a new key, shown in their new form as soon as the bundle is updated (26/12/2026)
- `TreeHistory::changedAfter()`: people who only lost a photo or a document left out, the history still telling of them (26/12/2026)

## v1.33.0

Media written inside a record, documents at any depth

- Media written inside a record of the GEDCOM, without a record of their own, imported with an id stable from one import to the next (25/12/2026)
- Documents browsed folder by folder at any depth, those outside any folder included, the search of a folder going through its sub-folders (25/12/2026)
- Thumbnails another tool drew, hidden files and links to folders left out of the documents (25/12/2026)
- Folder with an accent opened whatever the case of its address, addresses written in the case of the folder (25/12/2026)
- [BC-Break] `DocumentLibrary::folders()` names a folder by its path, `ROOT` for the media folder itself, and the folder of `genealogy_document` and `genealogy_document_folder` may hold `/`: join and part a path with `DocumentLibrary::path()` and `split()`, the folders right under one with `children()` (25/12/2026)
- `RecordMapper::VERSION` 14, so that an unchanged GEDCOM is read again (25/12/2026)

## v1.32.7

Media tied to their file whatever the folders they are sent in

- Media found by its file name in any folder of the zip or of the media folder, whatever its case, its accents or the folders written in the GEDCOM (25/12/2026)
- Media without a file listed after an import, on the back office, the console and the MCP tool `genealogy_import` (25/12/2026)
- QR codes of the PDFs drawn by the application, with its logo or a label, by a class extending `PersonQrCode` (`options()`, `size()`, and `name()` for the PDFs kept to be drawn again) (25/12/2026)
- `ChartStore::VERSION` 15, so that the PDFs are drawn again (25/12/2026)
- Address of the cover sheet in its own block `url`, for an application to leave out (25/12/2026)

## v1.32.6

History of the tree read lighter, 3d-force-graph 1.81.9

- History of the whole tree and people changed by an import read as columns instead of entities (25/12/2026)
- 3d-force-graph 1.81.9 (25/12/2026)

## v1.32.5

Agenda and history shown whole, steps to subscribe on each device

- Every event of a day shown on the agenda, the day a card opening a dialog where its people lead to their sheets (25/12/2026)
- Steps to subscribe to the agenda numbered for an iPhone, an Android phone, Outlook, a Mac and Thunderbird (25/12/2026)
- History of a person shown whole, no longer folded beyond five days (25/12/2026)
- Transcription in a text file saved by an older Windows editor read with its accents (25/12/2026)
- Address of a document still opened once it is kept in another format, a JPG in place of a PDF (25/12/2026)

## v1.32.4

Contact address of the 975L Community

- Contact address of the 975L Community author given in `composer.json` (25/12/2026)

## v1.32.3

Documents of a person two in a row on a phone, format on the picture

- Documents on a person's sheet two in a row on a phone, the sign of their format on the bottom right corner of the picture instead of in the button (24/12/2026)
- Day a PDF was drawn told between its picture and its button, as « Created: » and the date without the hour, the button holding its name alone (24/12/2026)
- « Download every PDF » in the main colour of the site again (24/12/2026)
- Second group of documents of a person titled « To view », the words shared with a mobile app (24/12/2026)

## v1.32.2

Documents of a person in rows on a phone, choices of people lighter

- Accounts and facts screens: the list of people reads only the columns of its labels (`PersonRepository::choices()`) (24/12/2026)
- Documents on a person's sheet one under the other on a phone, a small picture beside the label, tiles from 621px, the drawings shown whole in a 4:3 box (24/12/2026)

## v1.32.1

Folders under the search on the documents page

- Folders of `/documents` under the search, spaced as in the block « Documents », instead of stuck above it (23/12/2026)

## v1.32.0

Lasting id under the QR codes, look and address of the PDFs open

- Id of the person in the genealogy software written under the QR code of every PDF, the PDFs already drawn being drawn again when next opened (`ChartDrawing::$reference`) (23/12/2026)
- First id of a person kept for their papers when a later import numbers them otherwise (`Person::getReference()`, column `reference`, migration to run), found by the addresses, the search, the MCP tools and `c975l:genealogy:cover-sheets` (`PersonRepository::named()`) (23/12/2026)
- `PrintStyleInterface`, aliased by an application to print the wheel, the trees and the charts of the unions in its own colours, the PDFs kept being drawn again when the style changes (23/12/2026)
- `DocumentUrlProviderInterface`, aliased by an application to lead each QR code to the document itself instead of the page of the person (23/12/2026)
- Blocks `head`, `style` and `decoration` in the templates of the cover sheet and of the implexes, to restyle them without copying them (23/12/2026)
- Pictures of the charts and of the ancestor map redrawn after what they open: colours of the branches, trees drawn sideways, assembly plan of the A4 sheets, chart of the implexes, cover sheet, QR code on each PDF (23/12/2026)
- Buttons of the documents on a person's sheet in two parts, an icon then the label: an eye for a page seen on the site, a PDF sign instead of « (PDF) » with shorter labels, and « Created on click » until the PDF is drawn, that of the zip of every PDF like them with a zip sign (23/12/2026)

## v1.31.0

QR code of the person on every PDF

- QR code leading to the page of the person on the wheel, the trees, the charts of the implexes and their A4 sheets, clickable too, at the address given by `PersonUrlProviderInterface`, the PDFs already drawn being drawn again when next opened (23/12/2026)
- `PersonQrCode` draws the QR codes of the PDFs, `ChartDrawing` takes the address to print (`url`) (23/12/2026)
- [BC-Break] Constructors of `SheetPrinter`, `CoverSheet`, `AncestorImplexesPdf` (`PersonQrCode`), `TreePdf`, `WheelPdf` and `ImplexPdf` (`PersonUrlProviderInterface`) changed, for an application building them itself (23/12/2026)
- `ext-gd` required, the QR codes of the charts being drawn with it (23/12/2026)
- Pictures of the charts marked `aria-hidden`, the name of each being written beside it (23/12/2026)

## v1.30.3

Site name of the PDF footers leading to the site

- Logo and name of the site in the footer of every PDF lead to `site-url` (`PdfFooter::url()`), the PDFs already drawn being drawn again when next opened (23/12/2026)
- `c975l/core-bundle` `^1.126.2` (23/12/2026)

## v1.30.2

3d-force-graph 1.81.7

- 3d-force-graph 1.81.7 (23/12/2026)

## v1.30.1

PDF footer time in the site's timezone

- Day and time of the PDF footers in the `site-timezone` of the configuration, PHP's own for an unknown one, named after its city (`chart.footer_zone`, `chart.footer_zone_vowel`) or as `UTC` (23/12/2026)

## v1.30.0

Event notes and other names from the GEDCOM, logo in the PDF footers

- Notes of the events of people and families kept (`Event::getNotes()`), shown under the person's own events and unions on their sheet (`person/_event_notes.html.twig`) (23/12/2026)
- Residence telling nothing but a note kept (23/12/2026)
- Other names of a person kept with their kind (`Person::getOtherNames()`: second `NAME`, `NICK`, `_RUFNAME`), shown on their sheet, found by `PersonSearch`, filters `genealogy_name_label` and `genealogy_written_name` (23/12/2026)
- History kinds `event_note` and `other_name` (23/12/2026)
- MCP: `genealogy_person_get` gives `otherNames` and the `notes` of the events (23/12/2026)
- `RecordMapper::VERSION` 13, so that the next import of an unchanged file reads them (23/12/2026)
- Day and time of the drawing in the footer of every PDF, `chart.footer` taking `%date%`, a key overridden without it keeping no date (23/12/2026)
- Site logo before its name in the footer of every PDF, `{logo}` in `PdfFooter::text()`; `PdfDocument::addImage()` and `PdfCanvas::image()`, a logo taller than 64 pixels scaled down (23/12/2026)
- `ChartStore::VERSION` 11, so that the PDFs are drawn again (23/12/2026)
- `c975l/core-bundle` required at `^1.125.0` (23/12/2026)

## v1.29.1

Vendored 3D tree libraries updated

- 3d-force-graph 1.81.6 and three 0.188.0 (22/12/2026)

## v1.29.0

Tree checks: duplicates and impossible dates, person address provider

- `GedzipReader` stops an entry at the size it declares and does not write it when it yields more, as a zip bomb does, the GEDCOM entry refused, a media entry skipped (22/12/2026)
- `PersonIntroProviderInterface` (tag `c975l.genealogy.person_intro`) and `genealogy_person_intros()`: the introduction an application puts at the head of a person's sheet, out of the sheet's cache, sanitized as rich text (22/12/2026)
- Duplicates found after each import in DQL alone (`Duplicates`, `Duplicate`, table `genealogy_duplicate`): same names whatever case and accents, compatible sex, years at most two apart, never a parent and child; each pair answered same person or two (22/12/2026)
- `DateChecks`: dates that cannot be, union before birth or after death added to those of `AncestorReliability`, which reads them from there (22/12/2026)
- Back-office screen « Tree checks » (`TreeCheckController`), guided project `genealogy-tree-checks` and MCP tools `genealogy_duplicate_list`, `genealogy_duplicate_resolve`, `genealogy_date_issues` (22/12/2026)
- `PersonUrlProviderInterface` (`PersonUrlProvider` by default): the address of the cover sheet's QR code, which an application gives by an alias (22/12/2026)
- `RecordMapper::VERSION` 12, so that the next import of an unchanged file looks for duplicates (22/12/2026)

## v1.28.0

Footer on every PDF: file name, page and generating site

- [BC-Break] `SheetPrinter::poster()` and `sheets()` take the name of the file, printed with the page, the page count and the site in the footer of every page, a sheet's in its left margin (`PdfFooter`, `site-name`, `c975L/GenealogyBundle` when empty), charts drawn again (21/12/2026)
- Same footer on the cover sheet and the implexes PDFs, through the `footer` option of the PDF generator, numbering their pages under Dompdf too (21/12/2026)

## v1.27.0

Import and preparation locked by tree, calendar token by tree

- Import and preparation locks, and the preparation asked for, keyed by the tree's GEDCOM folder (`TreeLock`), so that a site holding several trees imports or prepares one while another does; `PreparationRequest` taking `TreeFoldersInterface` (21/12/2026)
- `CalendarTokenInterface`: the token of `/agenda/{token}.ics` read through it, `CalendarToken` reading `genealogy-calendar-token` by default, `CalendarController` taking it (21/12/2026)

## v1.26.0

PDF drawn on demand in one language, a picture per kind, tree state reset

- [BC-Break] Per-person previews removed (`PreviewStore`, route `genealogy_chart_preview`, `ChartStore::preview()`, `PersonChartProviderInterface::preview()`), as well as the previews of the tree and of the ancestor map (routes `genealogy_tree_preview`, `genealogy_ancestor_map_preview`, `AncestorPlaces::sketch()`), each button showing a picture of its kind (`public/images/charts/{kind}.svg`, `arbre.svg` and `carte.svg`), `PersonChart::$image` for a chart of the application (21/12/2026)
- Previews once drawn per person removed from `thumbnails` by the next preparation (21/12/2026)
- PDF drawn when first opened in the reader's language, a ring on its button meanwhile, the zip drawing those missing one by one under a progress bar (`public/js/charts.js`) (21/12/2026)
- `c975l:genealogy:books` drawing every PDF of every person in the language of `--locale`, never run by the preparation (21/12/2026)
- `ThumbnailStore::sweep()` removing the steps of thumbnails stopped midway, `PrepareCommand` taking `ThumbnailStore` (21/12/2026)
- `TreeStateInterface` and `TreeStateResetter`: the services keeping what they read of the tree forget it between two requests of a worker and when a site reads another tree within the same process (21/12/2026)

## v1.25.0

Lasting uids, lighter sheet, problem reports, charts of the application

- Citation carrying its scan named by its act alone on the sheet, its whole reference and addresses moved to the page of the act (21/12/2026)
- Legend of the life's events removed, their icon and text telling them (21/12/2026)
- Union title reduced to « Union » and the spouse's name, their details and dates beneath (21/12/2026)
- Period starting on a known day told « du 8 janvier 1851 à 1863 » (21/12/2026)
- History of a sheet telling once a line read twice the same day, the scan and PDF of one act or a document of the person and their union (21/12/2026)
- History dates above their entries on a phone, in a column from 621px (21/12/2026)
- Interactive tree and wheel filling a screen lower than 500px, as a phone held in landscape, under their zoom buttons, opening near the person: the tree at its drawn size, its parents above and children below, the wheel across the width (21/12/2026)
- Sheet of a person offered to visitor reports as `person`, a member reporting a problem from its foot, open by default (21/12/2026)
- Folders of the tree's files asked for to `TreeFoldersInterface` at each use, overridable by a site holding several trees, whose folders are left out of the renaming of the former ones (21/12/2026)
- Entity manager of the tree given to the services by the `c975l_genealogy.entity_manager` alias, which a site keeping each tree in a database of its own points to its entity manager, the accounts of the application still read in the default one (21/12/2026)
- Figures of the tree worked out once per import, kept in the cache tagged `genealogy_tree`, `genealogy_statistics` included (21/12/2026)
- Figures of the tree cached under a key of its database (21/12/2026)
- Date bounded by « before » or « after » giving no age (21/12/2026)
- Unions of one child left out of the children per union (21/12/2026)
- [BC-Break] `TreeStatistics` taking `TagAwareCacheInterface`, its longest lives given as xref, name and age, `people()` reading their sheets back (21/12/2026)
- `TreeStatistics::BIRTHS`, `DEATHS`, `dated()`, `life()`, `century()` and `ranks()` public, for an application adding figures of its own (21/12/2026)
- `BranchPalette` colouring the wheel, the interactive and printed trees, and the 3D tree alike: a hue per great-grandparent, shaded by great-great-grandparent, and a hue per child for the descendants (21/12/2026)
- PDF compressed, with object streams and a cross-reference stream (PDF 1.5), and a `UserUnit` for a page past 200 inches; every chart drawn again by the next preparation (21/12/2026)
- `data-zoom-max` and `data-zoom-near` of `public/js/zoom.js` for a drawing wider than the page (21/12/2026)
- Charts of the application (`PersonChartProviderInterface`, `PersonChart`) prepared, previewed, zipped first and listed on the sheet and by `genealogy_person_documents` (21/12/2026)
- Links of the application on the sheet and « My sheet » (`PersonLinkProviderInterface`, `PersonLink`, `genealogy_person_links()`), given by `genealogy_person_documents` (21/12/2026)
- `TreeImportedEvent` dispatched after each import (21/12/2026)
- Sheet a member is tied to given in the export of their data (`AccountDataProvider`) (21/12/2026)
- Folder of a document no longer drawn kept once an application claims it (`DrawingFolders::retired()`) (21/12/2026)
- Document of the application named with its A4 sheets as the bundle's charts (`DocumentName::titled()` given a folder ending in `-a4`) (21/12/2026)
- [BC-Break] Book removed: `BookBuilder`, `BookCover`, `BookNarrator`, `BookStore`, `BookController`, routes `genealogy_book`, `genealogy_book_retry` and `genealogy_person_pdf`, its guided project and `book.*` sentences, `prints/book/` purged unless claimed (21/12/2026)
- [BC-Break] `ChartStore` taking the chart providers, `ChartArchive`, `PreviewStore` and `PrintMcpProvider` no longer taking `BookStore`, `BooksCommand` drawing the charts alone (21/12/2026)
- Lasting `uid` (UUID v7) on `Person` and `Family`, given at the first import and never changed, the `_UID` of the file kept as `fileUid` (21/12/2026)
- Records of the file paired with those known by `RecordMatcher`: `_UID`, id with fingerprint, fingerprint, names with birth or parents, a key kept only when unique on both sides, then id alone and nearest names (21/12/2026)
- Pairs made by id alone or nearest names kept on `ImportLog` and listed « To check » on the GEDCOM screen, answered as the same person or two (`ImportChecks`, `genealogy_gedcom_check`) (21/12/2026)
- MCP tools `genealogy_import_checks` and `genealogy_import_check_resolve` (21/12/2026)
- Former xref address of a person or an implex redirected, never cached (302), to its uid for a member, a visitor left to the login (`LegacyXrefListener`) (21/12/2026)
- Accounts, facts, history, records not found, reports, invitations and drawings moved to the uid by the next import or `c975l:genealogy:prepare` run (`UidBackfill`), or by the first visit of a former xref address, each table through the manager mapping it, `RecordMapper::VERSION` raised to 11 (21/12/2026)
- Unique index on the xref of `Person` and `Family` dropped (21/12/2026)
- [BC-Break] Routes of a person on `{uid}` (`Person::ID_REQUIREMENT`), `PersonRepository::findOneByUidOrXref()` (21/12/2026)
- [BC-Break] `getXref()` of `Account`, `Fact`, `HistoryEntry` and `UnfoundRecord` replaced by `getUid()`, `AccountRepository::findXrefOf()` by `findUidOf()` (21/12/2026)
- [BC-Break] Rows of `TreeGraph`, keys of `ChartStore` and `PreviewStore`, CRUD fields, MCP outputs (`uid` added) and the calendar's event UID on the uid (21/12/2026)
- [BC-Break] `GedcomImporter` taking `RecordMatcher` and `UidBackfill`, `PrepareCommand` taking `UidBackfill`, `GedcomController` and `GenealogyMcpProvider` taking `ImportChecks` (21/12/2026)
- Removed the README's "bundle under development" warning (21/12/2026)
- Removed `minimum-stability: dev` and `prefer-stable` from `composer.json`, every dependency resolving to a stable release (21/12/2026)

## v1.24.0

Invitation of a relative from their sheet

- « Invite by email » on the sheet of a living person, for an administrator, the account opened by the link being tied to it (19/12/2026)
- Guided project « Invite a relative » (19/12/2026)
- Guided projects and block forms moved onto the shared bases of `c975l/core-bundle` (19/12/2026)
- Test holding every narration of the guided projects to its three languages (19/12/2026)
- `c975l/core-bundle` `^1.123` required (19/12/2026)

## v1.23.3

Lighter history of the tree

- History of the tree reading only the unions it tells of, and the names of its people by batches (17/12/2026)
- `3d-force-graph` updated to 1.81.0 (17/12/2026)

## v1.23.2

Abandoned drawing steps removed after a successful preparation

- Steps left by a drawing stopped midway removed at the end of a successful preparation, once an hour old (17/12/2026)

## v1.23.1

Fewer queries on the book and the person page

- Family tree reading the children with each union, and the places with the events (17/12/2026)
- Book reading the events of the people it narrates in a few queries (17/12/2026)
- Person page reading the unions with their spouses and children in one query, the grandchildren in another (17/12/2026)

## v1.23.0

Event families and types, the same day on a sheet, history dates in a column

- Drawing of the books stopped once a GEDCOM is dropped in the inbox, the scheduled preparation importing it only after the run (16/12/2026)
- Dates of the tree's history shown in a column beside what each day brought (16/12/2026)
- Days of the tree's history known exactly or as an upper bound merged under their date alone (16/12/2026)
- Twins fact worded « Twin brother of … » or « Twin sister of … » after the person's sex (16/12/2026)
- [BC-Break] Custom events named by their type, kept apart from their words in the new column `type` of `genealogy_event` (16/12/2026)
- Caption Gramps writes from an event's type and names dropped (16/12/2026)
- Couple's residence written by Gramps as a custom event read as a residence (16/12/2026)
- Events of a sheet's life shown behind the sign of their family in its colour, with a legend (16/12/2026)
- Families of events coloured on every page: work, home, military service, health and others beside births, unions and deaths (16/12/2026)
- Section « The same day » on a sheet, listing the births, marriages and deaths of others on the person's birthday (16/12/2026)
- History of a sheet shown with its dates in a column, merged under their date alone (16/12/2026)
- Documents in the history of a sheet linked to their page (16/12/2026)
- Field `type` of an event given by the MCP tool `genealogy_person_get` (16/12/2026)

## v1.22.1

Blank line before return in the cover sheet test fixture

- Blank line before the return of `TestTwig::coverSheet()` (16/12/2026)

## v1.22.0

Notable facts found by each import, history of the whole tree

- Notable facts found by each import and written once (`FactDetector`): short life, unknown father, abandonment, old father, several unions, twins, centenarian, Republican calendar, union between close relatives (16/12/2026)
- Facts hidden from the pages and the sheet, never found again by the next import (`Fact::isHidden()`, `fact_edit`) (16/12/2026)
- Rule of a fact found shown on its screen and over MCP (`Fact::getRule()`) (16/12/2026)
- History of the whole tree day after day, with the news among it (`TreeHistory::days()`, collection source `genealogy.history`, `genealogy_history_days`) (16/12/2026)
- [BC-Break] News no longer written by an import, `GedcomImporter` taking `FactDetector` instead of the translator (16/12/2026)
- Last file imported again once (`RecordMapper::VERSION` 9) (16/12/2026)
- [BC-Break] Portrait left off the cover sheet, `CoverSheet` no longer taking `ThumbnailStore` (16/12/2026)

## v1.21.1

Book drawing stopped by a newer import

- Drawing of the books stopped once a newer import arrives, the rest left to the next run on the new tree (15/12/2026)

## v1.21.0

Interactive wheel and tree over the whole page, growing from their person

- Interactive wheel and tree over the whole width of the page, whole at first in a frame leaving their tools in sight (`--genealogy-chart-height`) (15/12/2026)
- Interactive tree zoomed like the wheel, by its buttons, the wheel of the mouse or two fingers (15/12/2026)
- [BC-Break] `wheel.js` replaced by `zoom.js`, its buttons in `tree/_zoom.html.twig` (`data-zoom`, `.genealogy-zoom`) (15/12/2026)
- Cursor of the wheel and of the tree showing each person once linked to the one at the centre (`AncestorTree::line()`, `line` of `HourglassLayout`) (15/12/2026)
- Arrival of a person and of what came with them moved back to the creation a later file tells, for two people merged in the software (15/12/2026)

## v1.20.0

Printed documents kept in one folder per kind, named in the reader's language

- PDF of `prints` and their previews of `thumbnails` kept in one sub-folder per kind, named in English (`DrawingFolders`, `wheel/I1-fr-….pdf`), those already drawn moved when the container is built (14/12/2026)
- [BC-Break] `DocumentName` a service, naming the PDF and the zip handed over in the reader's language (14/12/2026)
- Person sheets (`fiche`), no longer drawn, and their previews removed by the next preparation (14/12/2026)

## v1.19.1

Value objects kept out of the services

- `WheelTick` and `EventRecords` excluded from the services, their autowiring broke the container of the sites (14/12/2026)
- Test of every service of the bundle being autowirable (14/12/2026)

## v1.19.0

Records tied to their events, ancestor wheel ticked and zoomed by mouse

- Civil records tied to their event at import, as attached in the software or by the ids ending their file name (`EventRecords`, `RecordMapper::VERSION` 8) (14/12/2026)
- Tick of a date leading to its own record before any other scan (14/12/2026)
- Green tick before a birth and after a death a scanned record attests, leading to it, on the interactive and printed wheels (`WheelTick`) (14/12/2026)
- Interactive wheel zoomed by the wheel of the mouse or two fingers, around the pointer (14/12/2026)
- Buttons of the interactive wheel side by side (14/12/2026)
- [BC-Break] `WheelPdf` and `TreeController` taking `EventActs` (14/12/2026)
- README film replaced by the one shot again (14/12/2026)

## v1.18.0

Cover sheet of each person, opening their book

- `CoverSheet` at `genealogy_cover_sheet` (`/personne/{xref}/page-de-garde`): who the person is, their family, the records held and missing, each linked, the address of their page as a QR code (14/12/2026)
- Cover sheet after the cover of the book, among the PDF of a person's page and in their zip (14/12/2026)
- `PersonRecords` telling the civil records held of a person from those missing, `RecordName` reading the names of the files (14/12/2026)
- Command `c975l:genealogy:cover-sheets` writing the cover sheets in a folder to print them in one go (14/12/2026)
- `cover_sheet` in the MCP tool `genealogy_person_documents` (14/12/2026)
- [BC-Break] `ChartStore` and `BookBuilder` taking `CoverSheet` (14/12/2026)

## v1.17.1

3D tree libraries updated

- `three` updated to 0.187.0 and `3d-force-graph` to 1.80.3 (14/12/2026)

## v1.17.0

Life told in order with its sources, documents named by their id

- `LifeLine` telling on each sheet the person's events, unions, births of their children and deaths of their closest relatives in order (14/12/2026)
- Sources written once under the event they prove, the section « Sources » and the sources of the family section gone, the rest as « Other sources » (14/12/2026)
- The name of an act leading to its page, every web address of a source, a note or a transcription clickable (14/12/2026)
- The day of a birth, marriage or death leading to the agenda, opened on it by `?jour=MM-DD` (14/12/2026)
- Address of a residence read from its `TYPE`, the `TYPE` of a custom event kept with its value, merged ids and empty residences left out (`RecordMapper::VERSION` 7) (14/12/2026)
- [BC-Break] PDF and zip named after the person, their id last (`DocumentName`), `ChartStore::fileName()` removed (14/12/2026)
- Media files ending with the ids of their people opened by their former name too, their pages still sharing a transcription (14/12/2026)
- [BC-Break] `Source::getUrl()` removed, replaced by `genealogy_citation_urls()` (14/12/2026)

## v1.16.0

History of the tree, interactive wheel, private folders in English

- [BC-Break] Private folders `livres`, `vignettes` and `sauvegardes` renamed `prints`, `thumbnails` and `exports` (13/12/2026)
- [BC-Break] Previews of the PDF kept in `thumbnails`, the sub-folder `apercus` gone (13/12/2026)
- `HistoryRecorder` recording in `genealogy_history` what each import adds, changes and removes (13/12/2026)
- Creation dates read from the GEDCOM (`CREA`, `_CREA`), the history going back before its first import (13/12/2026)
- History of each person on their sheet (13/12/2026)
- MCP tool `genealogy_history`, and the address of the interactive wheel in `genealogy_person_documents` (13/12/2026)
- Interactive ancestor wheel `genealogy_wheel`, zoomed and dragged, each ancestor opening their own (13/12/2026)
- Cursor going back in time over the interactive tree and wheel (13/12/2026)
- Interactive tree dragged from its boxes too (13/12/2026)
- [BC-Break] `GedcomImporter` taking `HistoryRecorder`, the links of `HourglassLayout` joining two people each (13/12/2026)
- `PrivateFoldersCacheWarmer` moving the former folders and the setting `genealogy-exports-folder` when the container is built (13/12/2026)

## v1.15.1

EasyAdmin 5.11 required

- `easycorp/easyadmin-bundle` ^5.11 required (12/12/2026)

## v1.15.0

The 3D tree smooth to turn and full screen

- The names of the 3D tree laid out once a frame, the page no longer frozen while it loads (08/12/2026)
- The links of the 3D tree drawn as one set of lines, those of the person chosen alone by 3d-force-graph, and lighter spheres, halving what is drawn each frame (08/12/2026)
- A button putting the 3D tree and its tools full screen, hidden where the browser cannot (08/12/2026)

## v1.14.1

The 3D tree loading three.js from its versioned url

- three.js imported from the url the template gives, the relative import answering 404 once compiled by AssetMapper (08/12/2026)
- The 3D tree saying it could not be drawn when three.js does not load (08/12/2026)

## v1.14.0

Implexes as their own PDF, sheet documents grouped and dated

- `AncestorImplexesPdf` drawing the implexes of the ancestors on A4, each ancestor leading to their sheet (08/12/2026)
- [BC-Break] Route `genealogy_ancestor_implexes` opening that PDF, kept by `ChartStore` as `ChartStore::IMPLEXES`, the route `genealogy_ancestor_implexes_preview` removed (08/12/2026)
- [BC-Break] Twig functions `genealogy_ancestor_implexes()` and `genealogy_implex_curve()` and the template `lineage/_implex_figures.html.twig` removed (08/12/2026)
- The book no longer holding the implexes, the zip opening on the book and holding the implexes (08/12/2026)
- The documents of the sheet in two groups, the PDF to download with the book first, then what is seen on the site (08/12/2026)
- The day and hour each PDF was drawn on its button, `ChartStore::drawn()` and `genealogy_pdf_dates()` (08/12/2026)
- MCP `genealogy_person_documents` giving the implexes, the map of the ancestors and when each PDF was drawn (08/12/2026)
- [BC-Break] `ChartStore` taking `AncestorImplexesPdf` and the cache, `PrintMcpProvider` taking `ChartStore`, `LineageExtension` no longer taking `AncestorImplexes` (08/12/2026)
- Books drawn again after this update (08/12/2026)

## v1.13.0

The whole tree in 3D around a person

- Route `genealogy_tree_3d` drawing in the browser the ancestors on a cone above the person and their descendants below, men as cubes and women as spheres, coloured by branch or by sex (08/12/2026)
- Every name shown as the camera comes near, a person found by name, a branch singled out, the view moved by the arrows, the tree laid out again around anyone (08/12/2026)
- Route `genealogy_tree_3d_data` and `TreeGraph` giving every person and family, kept until the next import (08/12/2026)
- A « 3D tree » button among the documents of the sheet, and `tree_3d` in the MCP `genealogy_person_documents` (08/12/2026)
- 3d-force-graph 1.80.2 and the core of three.js 0.186.0 served by the bundle, `config/vendor-assets.json`, `bin/vendor-assets.sh` and `VendorAssetsTest` (08/12/2026)

## v1.12.0

The book of a person complete: their sources, every record with its transcription

- `BookDocuments` gathering for the book the sources of the person and their unions, and the media of both and the scans their citations carry (08/12/2026)
- The sheet of the book listing the sources, the photos apart, then each record with its pictures and its transcription, the files of one record sharing one entry (08/12/2026)
- [BC-Break] `BookBuilder` taking `BookDocuments` in place of `ThumbnailStore` (08/12/2026)
- Books drawn again after this update (08/12/2026)

## v1.11.0

Implexes of the ancestors of a person, on their page and in the book

- `AncestorImplexes` counting by generation the places of a full tree, the Sosa numbers known and the different people filling them, and the ancestors holding several numbers (07/12/2026)
- `ImplexCurve` laying those figures out on a logarithmic scale, drawn by `lineage/_implex_curve.svg.twig` (07/12/2026)
- Route `genealogy_ancestor_implexes` showing the curve, the table of the generations and the ancestors found several times (07/12/2026)
- Route `genealogy_ancestor_implexes_preview` and a button « Implexes of the ancestors » among the documents of the sheet (07/12/2026)
- The book closing on the implexes of the ancestors, its curve inlined as a picture (07/12/2026)
- The unions between relatives leading the member to the implexes of their own ancestors (07/12/2026)
- MCP `genealogy_ancestor_implexes` (07/12/2026)

## v1.10.0

Unions between relatives, drawn with the records proving them

- Page `genealogy_implexes` listing the unions whose spouses were already related by blood, the closest ties first, offered to menus and cards (07/12/2026)
- `Implexes` finding those unions from the kinship of each couple (07/12/2026)
- `ImplexLayout` laying out a union between relatives once, drawn as SVG on the page and as PDF by `ImplexPdf` (07/12/2026)
- `ImplexProofs` listing the records proving each link, on the page and in the PDF (07/12/2026)
- `ChartStore::implex()` and route `genealogy_implex_pdf` keeping and opening that drawing until the next import (07/12/2026)
- `Kinship` telling a tie through one common ancestor only as half, shown on the kinship page (07/12/2026)
- MCP `genealogy_implexes`, and `half` in MCP `genealogy_kinship` (07/12/2026)
- The unions between relatives telling the member how each spouse is related to them, with the path (07/12/2026)
- `Kinship` naming as common ancestors the parents both lines' heads share, however each was reached (07/12/2026)
- Charts and their previews kept per language, named after it (07/12/2026)
- `ChartStore::purge()` removing at each preparation the charts of a former import (07/12/2026)
- `PreviewStore::purge()` removing at each preparation the chart previews named before the languages (07/12/2026)
- MCP `genealogy_implexes` kept until the next import (07/12/2026)

## v1.9.0

Missing sources of every generation on their own page, today in one card

- The button « I know something » across its card, the card of a missing record no longer marking it « Not found » (07/12/2026)
- [BC-Break] Route `genealogy_missing_source_unfound` removed, a record searched for in vain marked through MCP `missing_source_unfound_mark` (07/12/2026)
- The block « Missing sources » without the line telling its generation and count, its link to every generation inside the card under « I know something » (07/12/2026)
- A card of a missing record headed by its people's names, then the record and its full date (07/12/2026)
- The buttons « I know something » of a row lined up at the foot of their cards (07/12/2026)
- [BC-Break] `MissingSources::where()`, `HINTS` and `TOWN_HALL_YEARS` removed, the cards and MCP `missing_source_list` no longer guessing where to look (07/12/2026)
- Page `genealogy_missing_sources` listing every generation still missing records, offered to menus and cards, the block leading to it (07/12/2026)
- The page « Missing sources » telling a member not linked to a sheet so, rather than that nothing is missing (07/12/2026)
- `MissingSources::generations()` and `tie()`, each card telling how its people are related to the member with the way to the path (07/12/2026)
- A sheet showing its person's missing records whatever their generation (07/12/2026)
- MCP `missing_source_list` giving any generation, the tie of each person and the count of every generation (07/12/2026)
- A PDF's document page opening the file from its thumbnail, without the button « See the file » (07/12/2026)
- [BC-Break] `DocumentLibrary::neighbours()` replaced by `file()` (07/12/2026)
- A breadcrumb « Documents › folder › document » on the pages of a folder and of a document, in place of the buttons to the folder and the documents around it (07/12/2026)
- The block « Today in the family » showing the day's events in one card twice as wide under its date, the link to the agenda inside it (07/12/2026)

## v1.8.0

Missing sources asked of the members, records opening on their page

- A citation carrying a scan reading « See the record » on the sheet instead of its whole transcription, its note kept when the scan has no document page (07/12/2026)
- The documents of a sheet opening on their document page instead of the file (07/12/2026)
- A picture read on its document page and opening over it with UiBundle's `c975LUi:Image:Zoom` (07/12/2026)
- `TranscriptionIndex` reading the transcription of a document from the note of its media or of a citation carrying it, shared by the files of one record (07/12/2026)
- The documents searched in their transcription as well as in their name, those named listed first (07/12/2026)
- MCP documents and media giving the same transcription as the document page (07/12/2026)
- The link of a news suggesting « /noms » (07/12/2026)
- `MissingSources` listing the records the nearest generation of a person's ancestors still misses, with where to look for each (07/12/2026)
- Block `genealogy_missing_sources` showing them as cards for the member's own ancestors, and the sheets of their people (07/12/2026)
- Form `genealogy_missing_source` telling about a missing record, seeded in UiBundle's form system and prefilled with the record and the member (07/12/2026)
- `UnfoundRecord` marking a record searched for in vain, from its card, the back office « Records not found » or MCP (07/12/2026)
- MCP `missing_source_list`, `missing_source_unfound_list`, `missing_source_unfound_mark` and `missing_source_unfound_remove` (07/12/2026)
- `AncestorReliability::proves()` telling whether a citation proves what it is written on (07/12/2026)
- The block « Today in the family » showing its events as cards (07/12/2026)

## v1.7.0

An event and the dates of a union written the same way everywhere

- `c975LGenealogy:Event:Line` component writing an event as the sheet, the place page and the book do (05/12/2026)
- `c975LGenealogy:Union:Dates` component writing the dates of a union with the ticks leading to their records, on the sheet as on the tree (05/12/2026)
- The book redrawn with its unions' events written by the component (05/12/2026)

## v1.6.0

A person written the same way on every page and document

- [BC-Break] A person written everywhere as « Louis MARTIN » then life span and id, `Person::getFullName()` putting the surname in capitals (05/12/2026)
- [BC-Break] `genealogy_years` writing a death known without the birth « ? – 1850 », as the charts do (05/12/2026)
- `genealogy_details` filter, `EventActs::details()` and `c975LGenealogy:Person:Name` component for a person's name, life span and id (05/12/2026)
- Every box of the printed trees, descendants and spouses included, and the interactive tree showing the id of its person (05/12/2026)
- The agenda writing a person « Louis MARTIN » as well (05/12/2026)
- The wheel showing all the given names where they hold, and the id in every sector (05/12/2026)
- French book sentences eliding « de » before a name starting with a vowel (05/12/2026)
- A whole preparation dropping the cached tree first, so that pages and books follow an update of the bundle (05/12/2026)

## v1.5.0

Every PDF of a person in one zip, ancestors named by their id

- Every PDF of a person downloadable in one zip from a button of their sheet, also given over MCP (05/12/2026)
- PHP's zip extension required (05/12/2026)
- README: a tree imported before 1.4.0 imported again to show the full dates (05/12/2026)
- [BC-Break] Ancestors named by their id instead of their Sosa number on the wheel, the trees, the book and the reliability page, the `chart.sosa`, `chart.sosa_legend` and `chart.sosa_url` keys and the label closure of `WheelLayout::of()` removed (05/12/2026)

## v1.4.4

Rector and PHPStan no longer pinned

- Rector and PHPStan no longer pinned, the CI installing Rector in its latest release again (05/12/2026)

## v1.4.3

PDF previews tested by the CI

- ImageMagick allowed to read PDF in the CI, so the previews of the charts are tested there (05/12/2026)

## v1.4.2

Quality tools updated

- Quality tools updated to PHPStan 2.4.0 and Rector 2.9.3, Rector's new rules applied (04/12/2026)

## v1.4.1

Rector and PHPStan pinned

- Rector and PHPStan pinned in require-dev to the versions checked on every c975L bundle, Rector no longer installed by the CI (04/12/2026)

## v1.4.0

Full dates, PDF charts' names linked to sheets, OpenSSF Scorecard

- OpenSSF Scorecard run weekly, its badge in the README (04/12/2026)
- README film replaced by the one shot again (04/12/2026)
- Tests format the dates in French whatever the machine's language, as the CI runner's is English (04/12/2026)
- [BC-Break] Birth, death, marriage and divorce dates shown as DD/MM/YYYY, MM/YYYY or the year, as far as they are known (04/12/2026)
- Approximate and bounded dates marked in short in the reader's language: « v. 1850 », « av. 1850 », « ap. 1850 », « 1850/1860 » (04/12/2026)
- `Person::birthDate` and `Person::deathDate` columns filled at import (`RecordMapper::VERSION` 6), `Event::getDateKey()` and `Event::getEndYear()` (04/12/2026)
- `EventActs::format()`, `date()`, `lifeDate()`, `lifeSpan()` and `unionDates()`, the one formatter of the dates, taking the translator `EventActs::translator()` gives; `EventActs::year()`, `WheelLayout::years()` and `TreeLayout::unionYears()` removed (04/12/2026)
- [BC-Break] Twig function `genealogy_union_dates()` replaces `genealogy_act_year()` (04/12/2026)
- [BC-Break] `HourglassLayout::of()`, `WheelLayout::of()` and `PersonRepository::choices()` take that translator, `ActExtension` and `TreeController` the `TranslatorInterface` (04/12/2026)
- Wheel writes the dates in full where they hold at a readable size, the years otherwise, their qualifier kept (04/12/2026)
- Interactive tree boxes as wide as their dates and union, printed trees cutting only the text after the dates (04/12/2026)
- Dates beside a name kept on one line in the lists (04/12/2026)
- Names on the printed trees and the wheel lead to the person's sheet, `PdfCanvas::turnedLink()` for the wheel's slanting lines; `TreePdf` and `WheelPdf` take the `UrlGeneratorInterface` (04/12/2026)

## v1.3.1

CI actions bumped, Dependabot grouped in one pull request

- CI actions bumped: checkout v7.0.1, setup-php 2.40.0, setup-python v7.1.0 (04/12/2026)
- Dependabot groups the action updates in one monthly pull request (04/12/2026)

## v1.3.0

Printed trees, kinship, ancestor map and statistics of the tree

- Books embed a JPEG thumbnail beside the WebP of the pages (`ThumbnailStore::FOR_BOOK`), a book back to its weight (03/12/2026)
- Trees of all the ancestors, all the descendants or both (hourglass) as PDF drawn sideways, on one poster or A4 sheets (`TreePdf`, `TreeLayout`) (03/12/2026)
- Implex drawn once in the printed trees, met again pointing to the first Sosa number or to their descendants shown elsewhere (03/12/2026)
- Routes `genealogy_chart_tree` and `genealogy_chart_tree_sheets`, their buttons and previews on the sheet (03/12/2026)
- Twig function `genealogy_chart_needs_sheets()`, `genealogy_wheel_needs_sheets()` kept as its alias (03/12/2026)
- Posters and A4 sheets printed by `SheetPrinter` from a `ChartDrawing`, sheets past Z named AA, AB… (03/12/2026)
- [BC-Break] `WheelStore` renamed `ChartStore`, `WheelPdf` taking `SheetPrinter`, `WheelPdf::MIN_A4_TEXT` moved to `SheetPrinter` (03/12/2026)
- Sheet button « Interactive tree » instead of « See the tree » (03/12/2026)
- MCP tools `genealogy_person_documents` (the addresses of what a person's sheet leads to) and `genealogy_prepare` (the whole preparation asked for the next run, `PreparationRequest`) (03/12/2026)
- [BC-Break] Sheet printed alone given up for the book which opens with it, `genealogy_person_pdf` sending there (301), `BookStore::sheet()`, `BookBuilder::sheet()` and `PreviewStore::SHEET` removed (03/12/2026)
- Book without its final table of every ancestor, the printed tree of the ancestors holding them (03/12/2026)
- Dashboard tile « Prepare everything again » asking the same preparation of the next scheduled run (`GenealogyShortcutProvider`, `management_genealogy_prepare`) (03/12/2026)
- Guided project « Prepare everything again after an update » leading to that tile (03/12/2026)
- `ChartCatalog` telling which charts of a person are shown and need A4 sheets, for the sheet and the MCP tools (03/12/2026)
- README and skill telling to run `c975l:genealogy:prepare --all` after an update changing the drawings (03/12/2026)
- Added `SECURITY.md`, vulnerabilities reported privately through GitHub (03/12/2026)
- CI actions pinned by SHA, kept up to date by Dependabot (03/12/2026)
- Kinship of two people through their closest common ancestors, with its civil degree and the two lines (`Kinship`, `genealogy_kinship`), the member by default (03/12/2026)
- People search leading to the kinship with a person (`PersonSearchComponent::$kinshipOf`) (03/12/2026)
- Sheet telling how the person is related to the member, leading to the path between them (`genealogy_kinship_with()`), instead of a « Kinship » button (03/12/2026)
- Green tick before a birth or marriage and after a death or divorce a scanned record attests, leading to it, on the interactive and printed trees (`EventActs`, `genealogy_act()`) (03/12/2026)
- Citations keeping the id of the scan cited, `RecordMapper::VERSION` 5 (03/12/2026)
- Union years of the couples on the interactive tree, on the father's box and in the spouse's own box under a descendant in the printed trees, a descendant with several couples drawn once per couple with its own children (03/12/2026)
- Previews of the charts asked for under the version of the drawings, a browser never keeping one drawn before (`genealogy_chart_version()`) (03/12/2026)
- Links in the PDF charts (`PdfCanvas::link()`), placed by `SheetPrinter` on posters and A4 sheets (03/12/2026)
- Sosa numbers explained under the title of the wheel and of the trees, linked to Wikipedia (03/12/2026)
- Birthplaces of the ancestors on the map then by generation (`AncestorPlaces`, `genealogy_ancestor_map`), markers and titles coloured and numbered by generation (`genealogy_ancestor_pin`), its button and preview among the documents of the sheet (`genealogy_ancestor_map_preview`) (03/12/2026)
- Sheet without its years repeated above it, document buttons no longer underlined on hover (03/12/2026)
- Statistics of the tree: longevity, age at marriage and children by century, names most borne, longest lives (`TreeStatistics`), under their title on « Explore » (03/12/2026)
- MCP tools `genealogy_kinship`, `genealogy_ancestor_places` and `genealogy_statistics` (`LineageMcpProvider`) (03/12/2026)
- `FamilyTree::people()` and `families()`, `AncestorReliability::YOUNGEST_PARENT` and `LONGEST_LIFE` public (03/12/2026)

## v1.2.0

Wheels kept as PDF, thumbnails and previews as WebP

- Ancestor wheels kept as PDF beside the books (`WheelStore`), drawn ahead with them, until the next import (01/12/2026)
- Thumbnails and previews drawn as WebP (`ThumbnailStore::webp()`), the JPEG ones pruned (01/12/2026)

## v1.1.1

Folders under the documents search, pages without a repeated title

- Folders of documents under the search of the block « Documents », Twig function `genealogy_document_folders` back (01/12/2026)
- « Explore »: the letters of the places above their map (01/12/2026)
- Pages of the bundle no longer repeating their title in their first section (01/12/2026)

## v1.1.0

Tree, documents, sources, agenda and book cover

- Book cover composed in the back office as the shared block `genealogy-book-cover`, dated the day the book is made (30/11/2026)
- Book drawn after a waiting page showing its steps, a failed or killed drawing tried again from it (30/11/2026)
- `c975l:genealogy:books`: the books and previews of every person drawn ahead, the members' people first, a failure there never shown to the member (30/11/2026)
- Members' agenda on `/agenda`, month by month, with the address to subscribe to, and block « Today in the family » (`genealogy_today`) (01/12/2026)
- Xref collation dropped on SQLite, its schema created without `utf8mb4_bin` (01/12/2026)
- Documents of the media folder browsed by folder and searched by name on `/documents`, a document with its transcription, people and neighbours (01/12/2026)
- `genealogy-exports-folder`: saves of the genealogy software downloaded on `/sauvegarde/{name}`, declared to the backups (01/12/2026)
- Blocks « Documents » (`genealogy_documents`), « Featured documents » (`genealogy_featured_documents`) and « Saves and exports » (`genealogy_exports`) (01/12/2026)
- MCP tools `genealogy_document_list`, `genealogy_document_get` and `genealogy_export_list` (01/12/2026)
- `c975l:genealogy:thumbnails` draws the thumbnails of the documents too (01/12/2026)
- Sources (`Source`) and their citations on people, families and events, the scans of the citations among the media (01/12/2026)
- Links (`WWW`) and associations (`ASSO`) of a person, Gramps' military, medical and property events read (01/12/2026)
- Sheet: sources under each event and of the person, sources of each union, other ties and links (01/12/2026)
- MCP `genealogy_person_get`: sources, links and associations (01/12/2026)
- GEDCOM kept in `private/medias/genealogy/gedcom`, declared to the backups (01/12/2026)
- GEDCOM dropped by FTP in `private/medias/genealogy/inbox` imported every ten minutes by `c975l:genealogy:prepare` once untouched for two minutes (01/12/2026)
- MCP tool `genealogy_import` (01/12/2026)
- GEDZIP (GEDCOM 7 zip) accepted wherever a GEDCOM is, its media written into the media folder once it is imported (01/12/2026)
- Media folder by default in `private/medias/genealogy/medias`, declared to the backups; a relative media path kept whole, its file name read in a flat media folder (01/12/2026)
- Books and thumbnails in `private/medias/genealogy/livres` and `vignettes` declared to the backups (01/12/2026)
- `c975l:genealogy:prepare`: inbox imported, then thumbnails and books drawn after each import or drop, one task scheduled every ten minutes (01/12/2026)
- Books and thumbnails kept in `private/medias/genealogy/livres` and `vignettes` instead of `var/` (01/12/2026)
- Reliability of the ancestors on `/fiabilite/{xref}`: proven, sourced or unsourced, per generation, with the dates to check (01/12/2026)
- Certainty (`QUAY`) and attached scan of each citation read; the last file is imported again (01/12/2026)
- MCP tools `genealogy_reliability` and `genealogy_agenda` (01/12/2026)
- Collection sources named by translation keys of the `ui` domain (01/12/2026)
- Block « Documents » reduced to the search, the folders offered on « Explore »; Twig function `genealogy_document_folders` removed (01/12/2026)
- « Explore » page (`/explorer`): people search, letters of the surnames, places and folders of documents (01/12/2026)
- Births, unions and deaths coloured on the sheets, places, agenda and block of the day, with a legend on the agenda (01/12/2026)
- [BC-Break] « My family » page removed, replaced by the block « My sheet » (`genealogy_me`) (01/12/2026)
- Claim on `/qui-suis-je` landing on the member's sheet (01/12/2026)
- Tree around a person on `/arbre/{xref}`: an hourglass of three generations each way drawn on the server as an SVG (`HourglassLayout`) (01/12/2026)
- Each box of the tree opening the tree around its person, an arrow where it goes on (01/12/2026)
- [BC-Break] `/topola`, its viewer and `GedcomRedactor` removed (01/12/2026)
- Sheet alone as a PDF on `/personne/{xref}/pdf`, kept beside the books and drawn ahead with them, among the documents drawn with its preview (01/12/2026)
- Previews of the wheel, the book and the sheet drawn ahead with the books of the tied people; their buttons lined up in A4-shaped boxes (01/12/2026)
- Agenda laid out as a month calendar, the events beyond three folded, with the bundle's own stylesheet (01/12/2026)
- Fingerprints of the books, covers and sheets cached until an import or the cover changes them (01/12/2026)
- Previews of the wheel named without loading the tree (01/12/2026)
- Menu link « My sheet » (`genealogy_my_sheet`, `/ma-fiche`): the member's sheet once tied, the choice of who they are otherwise, changed from their own sheet (01/12/2026)
- Blocks of the bundle introduced by a text under their title (`content`), the two read as one section (01/12/2026)
- Saves as large buttons holding their format, its use, the file, its day and its size (`genealogy_export_use`) (01/12/2026)
- Tree preview (`genealogy_tree_preview`, `/arbre/{xref}/apercu.svg`) among the documents of the sheet, replacing the « See the tree » button (01/12/2026)
- Tree drawn at its own size, centred on the person, moved by dragging its background or with the scrollbar (`public/js/tree.js`) (01/12/2026)
- Thumbnails of the sheet, the featured documents and the previews in square boxes on UiBundle's listing gabarit (01/12/2026)
- « Explore » without the folders of documents, the places shown on their map with their letters; places listed by first letter (01/12/2026)
- Every search insensitive to accents and case, documents included (`SearchText`) (01/12/2026)
- Documents found shown under the field as the member types (`DocumentSearch` component) (01/12/2026)
- « My sheet » proposing the people as the member types, each with « Tie to this person » (`PersonSearch` component, `claim`) (01/12/2026)
- `genealogy-contact-url`: the site's contact page offered on « My sheet » to a member not found in the tree (01/12/2026)
- Wheel widened to hold its whole title when it has only a generation or two (01/12/2026)
- Guided project « Compose the cover of the books » (01/12/2026)
- Each people search field with an id of its own (01/12/2026)
- People proposed as the member types from three characters on, Live component `c975LGenealogy:PersonSearch`, in the search block and page (01/12/2026)
- Photos and documents shown as smaller thumbnails; family titles flush left; « Family agenda » as a button (01/12/2026)
- Wheel on one A4 page when it holds there with its smallest text at 1.6 mm at least, reduced only as much as needed, its A4 sheets offered only otherwise (01/12/2026)
- Buttons of the wheel, its A4 sheets and the book showing their first page (`PreviewStore`, `/apercu/{kind}/{xref}`) (01/12/2026)
- Stories of the ancestors as cards, the generation first (01/12/2026)
- Tie of the account to a sheet shown and changed from « My family » (`?changer=1`), its button and the reliability one gone from the sheets (01/12/2026)
- Members' pages parted by UiBundle's tight rhythm (`blocks blocks--tight`) (01/12/2026)
- README: links to the bundle page, tutorials and demo, the showcase film's poster opening its YouTube video (01/12/2026)

## v1.0.0

News of the genealogy, members tied to any sheet, events' addresses

- News of what was added to the genealogy: `NewsItem`, back-office screen, collection source `genealogy.news`, MCP tools `news_*` and guided project (30/11/2026)
- An import bringing new people or documents writes its news (30/11/2026)
- Block « Search in the tree » (`genealogy_search`) (30/11/2026)
- Members' pages offered as targets of menus and cards (30/11/2026)
- « Who are you? » on « My family » for a member not tied yet, and their photos and documents there (30/11/2026)
- MCP tool `genealogy_media_list`: the media with their transcription and people, or only those not transcribed yet (30/11/2026)
- Back-office screens renamed `GenealogyFactCrudController` and `GenealogyAccountCrudController`, clear of a site's own (30/11/2026)
- « Tie my account to this sheet » on every person sheet (30/11/2026)
- Address of the events read from `ADDR`, its city and country as the place when no `PLAC` names one (30/11/2026)
- `RecordMapper::VERSION` in the import checksum, the same file read again by a mapper reading more (30/11/2026)
- Requires `c975l/core-bundle` ^1.108 (30/11/2026)

## v0.1.0

Imports the GEDCOM of a genealogy software as a copy of the tree

- People, families, events, places and media read from a GEDCOM 5.5.1, kept under the ids of the genealogy software (30/11/2026)
- Header, submitter and addresses never read (30/11/2026)
- A file that is no GEDCOM or holds nobody refused, a failed import leaving the tree as it was, one import at a time (30/11/2026)
- UTF-16 and ANSI exports read as UTF-8 (30/11/2026)
- ANSEL exports refused with a message to export again in UTF-8 (30/11/2026)
- Ids told apart by case, xref columns in `utf8mb4_bin` (30/11/2026)
- Transcriptions read from the notes of the media (30/11/2026)
- `genealogy-media-root`: folder a media path is kept from (30/11/2026)
- Back-office screen « Tree (GEDCOM) » and `c975l:genealogy:import`, an identical file changing nothing (30/11/2026)
- Guided project « Import the tree » (30/11/2026)
- [BC-Break] `DocumentName` a service, naming the PDF and the zip handed over in the reader's language (14/12/2026)
- Person sheets on `/personne/{xref}`, cached until the next import (30/11/2026)
- « My family » on `/ma-famille`: coming birthdays and close family of the person a member's account is tied to (30/11/2026)
- Back-office screen « Accounts and sheets » and its guided project, the tie erased with the account (30/11/2026)
- Demo dataset: a fictional family over four generations (30/11/2026)
- Ancestor wheel as a printable vector PDF, as one poster or as overlapping A4 sheets with an assembly plan (30/11/2026)
- Media files served to members from `genealogy-media-folder`, outside the public folder (30/11/2026)
- Thumbnails drawn by Imagick and kept under the fingerprint of their file, and `c975l:genealogy:thumbnails` (30/11/2026)
- Printable book per person on `/livre/{xref}`, drawn once per fingerprint of its HTML through UiBundle's PDF engine (30/11/2026)
- Search of the people on `/recherche` (30/11/2026)
- Surname index on `/noms`, places on a map on `/lieux` and `/lieu/{id}` (30/11/2026)
- Tree opened in the Topola viewer through a signed copy of the GEDCOM without submitter nor contact details (30/11/2026)
- Yearly calendar of the births, marriages and deaths on `/agenda/{token}.ics`, behind `genealogy-calendar-token` (30/11/2026)
- Facts about the people, their back-office screen and guided project, shown on the sheets and in « My family », offered to the « collection » block (30/11/2026)
- MCP tools: people searched and read, last import, ties between accounts and sheets, facts, surnames and places (30/11/2026)
