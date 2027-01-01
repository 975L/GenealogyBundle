# GenealogyBundle

[![GitHub](https://img.shields.io/github/license/975L/GenealogyBundle)](https://github.com/975L/GenealogyBundle/blob/main/LICENSE)
[![Packagist Version](https://img.shields.io/packagist/v/c975l/genealogy-bundle)](https://packagist.org/packages/c975l/genealogy-bundle)
[![PHP Version](https://img.shields.io/packagist/php-v/c975l/genealogy-bundle)](https://packagist.org/packages/c975l/genealogy-bundle)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/975L/GenealogyBundle/badge)](https://scorecard.dev/viewer/?uri=github.com/975L/GenealogyBundle)

<p align="center"><img src=".github/images/GenealogyBundle.svg" alt="GenealogyBundle"></p>

**Your family tree on your site, read from the GEDCOM your genealogy software exports: no static export to upload, no copy to keep in step by hand.**

**[Bundle page](https://bundles.975l.com/en/pages/genealogy-bundle) · [Tutorials](https://bundles.975l.com/en/tutoriels/genealogy-bundle) · [Live demo](https://bundles.975l.com/demo/) · [Demo back-office](https://bundles.975l.com/demo/login)**

[![Watch the GenealogyBundle film](.github/images/showcase.jpg)](https://youtu.be/117p1oWAhWU)

▶ [Watch the film](https://youtu.be/117p1oWAhWU) · [GenealogyBundle's page](https://bundles.975l.com/en/pages/genealogy-bundle)

> **TL;DR** — GenealogyBundle imports the GEDCOM exported by Gramps (or any genealogy software writing GEDCOM 5.5.1) as people, families, events, places and media, kept under the ids of the software so that whatever points to a person survives the next import. The tree itself stays in the software. It rests on CoreBundle; install it with Composer, then follow the installation steps.

## What you get

- The GEDCOM sent from the back office or the console becomes the tree of the site, an identical file changing nothing
- People, families, events, places with their coordinates, media and their transcriptions, the sources each cites, the links and godparents of a person
- Records kept under the ids of the genealogy software (`I0001`), a person the file no longer holds being removed
- The header of the file (the submitter's address, phone, email) never read; the address of an event read for the members only, its city becoming its place when no `PLAC` names one
- Person sheets, a « My sheet » block leading each member to theirs, an ancestor wheel, trees of all the ancestors, all the descendants or both, the sources, photos and records of each person with their transcriptions, and room for the charts and links of the application
- A search of the people, a tree around each person drawn on the site, and a yearly calendar of the births, marriages and deaths for an agenda application
- Facts and stories about the people, written on the site or found by each import (a very short life, an unknown father, twins, a centenarian...), shown on their sheet
- The history of the whole tree day after day, with the news written on the site among what the imports brought
- A people search block and the members' pages offered to menus and cards, to compose the members' home page

## Quick start

```bash
composer require c975l/genealogy-bundle
```

Then follow the full [installation](#installation) section below.

## For AI agents

- **Skills**, read straight from `vendor/c975l/genealogy-bundle/skills/` by a coding agent (see [AI agent skills](#ai-agent-skills)):
  - [c975l-genealogy](skills/c975l-genealogy/SKILL.md) — the import, the entities and the rules an agent must keep about ids, addresses and transcriptions

## Reference

> **For developers** — `GedcomStore::replace()` keeps a new GEDCOM and imports it, `GedcomImporter::import()` brings a file into the database, `GedcomParser` reads it into `GedcomNode` records, `GedcomDate::parse()` reads a GEDCOM date. A person is named by `Person::getReference()`, the first id the genealogy software gave them (`getXref()` being the one of the last import), never by its database id.

### Contents

- **Setup** — [requirements](#requirements) · [installation](#installation)
- **Using it** — [importing the tree](#importing-the-tree) · [checks of the tree](#checks-of-the-tree) · [what is read](#what-is-read) · [history](#history) · [members' pages](#members-pages) · [ancestor wheel](#ancestor-wheel) · [printed trees](#printed-trees) · [kinship, ancestor map and statistics](#kinship-ancestor-map-and-statistics) · [facts](#facts) · [news](#news) · [home page blocks](#home-page-blocks) · [calendar](#calendar) · [MCP tools](#mcp-tools) · [media and thumbnails](#media-and-thumbnails) · [documents](#documents) · [charts and links of the application](#charts-and-links-of-the-application) · [cover sheet](#cover-sheet) · [translations](#translations) · [guided projects](#guided-projects) · [what it does not contribute](#what-this-bundle-deliberately-does-not-contribute) · [AI agent skills](#ai-agent-skills)

---

## Why GenealogyBundle

Add GenealogyBundle on top of the shared [CoreBundle](https://github.com/975L/CoreBundle) foundation when a site shows a family tree kept in a genealogy software. The usual way, a static web export of the software uploaded after each change, weighs gigabytes, cannot be searched or cached by the site, and knows nothing of its members. Here the site reads the GEDCOM itself: one file to send, and the pages are the site's own.

> [!TIP]
> If this project **helps you save development time**:
>
> - [**star** it on GitHub](https://github.com/975L/GenealogyBundle) — helps others find it
> - [**open an issue**](https://github.com/975L/GenealogyBundle/issues/new) to share how you use it — genuinely useful feedback
>
> And if you'd like to support the work directly, the **Sponsor** button at the top of the GitHub page is there for that. Thank you!

---

## Features

- A GEDCOM 5.5.1 read line by line (`GedcomParser`), its `CONC` and `CONT` continuations folded and its `@@` unescaped, whatever its line ends, byte order mark or encoding (UTF-8, UTF-16, ANSI), an ANSEL file refused with a message asking to export it again in UTF-8
- The header, the submitter and the trailer left out: they describe whoever wrote the file, never the tree
- People (`Person`): given names and surname, the other names they bear with their kind (`getOtherNames()`: birth name, « also known as », nickname, usual given name...), sex, life span, the family they are a child of, their notes and media
- Families (`Family`): the couple, the children and the events of the union (marriage, divorce...)
- Events (`Event`): their kind (the GEDCOM tag), their date as written and read by `GedcomDate` into a sortable key and a qualifier (about, before, between...), their place and value (the occupation of an `OCCU`), their notes (`getNotes()`), in the order the software wrote them
- Places (`Place`): once whatever the number of events held there or the case and accents they are written with, with the coordinates of the file, a place nobody uses any more removed
- Media (`Media`): a path kept from the media folder on, a title, and the note of the media, which is the transcription of a scanned record
- A lasting id per person and family (`uid`, a UUID v7 given at the first import and never changed), on which the routes, the accounts, the facts, the history and the drawings rest, the ids of the software kept beside it as it writes them, case included (`I1` and `i1` are two people, the xref columns in `utf8mb4_bin`); a route takes the uid or, redirected (302, never cached) to it, a former id (`Person::ID_REQUIREMENT`, `LegacyXrefListener`)
- An import that updates each record under its id rather than emptying the tables, and removes what the file no longer holds (`GedcomImporter`), recorded with the file's sha256 (`ImportLog`)
- A person's sheet (`/personne/{uid}`): how they are related to the member (`genealogy_kinship_with()`), life span, occupations, other names, their [life](#a-persons-life) with the notes on their own events and unions and the sources it is read in, notes, close family and records, cached until the next import
- The blocks of the bundle take a title and a text introducing them (`content`, rich text), read as one section.
- Block « My sheet » (`genealogy_me`): the link to the member's sheet and to the tree centred on them once their account is tied to who they are in the tree (`Account`), by themselves or an administrator, the search where they find themselves otherwise, the tie erased with the account (`UserAnonymizedEvent`)
- An ancestor wheel as a printable vector PDF, as one poster or as overlapping A4 sheets with an assembly plan (`WheelPdf`), see [ancestor wheel](#ancestor-wheel)
- Trees of all the ancestors, all the descendants or both (hourglass) as printable vector PDF, drawn sideways, as one poster or as A4 sheets (`TreePdf`), see [printed trees](#printed-trees)
- Every PDF of a person in one zip, from a button of their sheet (`ChartArchive`), see [every PDF at once](#every-pdf-at-once)
- The kinship of two people (`/parente/{uid}`, `Kinship`): the tie named through their closest common ancestors (uncle, first cousin once removed...), its civil degree and the two lines up to those ancestors, with the member by default, see [kinship, ancestor map and statistics](#kinship-ancestor-map-and-statistics)
- The namesakes of a person on their sheet (`genealogy_homonyms()`, `Homonyms`): the people of the same surname sharing a given name, and their ancestors of the same first given name, see [a person's life](#a-persons-life)
- The unions between relatives (`/implexes`, `Implexes`): every couple whose spouses were already related by blood, the closest ties first, each with its tie, its drawing shown on the page and opened as PDF (`/implexes/{uid}.pdf`), the records proving each link and how each spouse is related to the member
- The birthplaces of a person's ancestors on UiBundle's map, each generation in its colour and number, then generation after generation (`/carte/{uid}`, `AncestorPlaces`)
- How far a person's ancestors fold onto themselves, as a PDF (`/ancetres/{uid}/implexes`, `AncestorImplexes`, `AncestorImplexesPdf`): per generation the places of a full tree, the Sosa numbers known and the different people filling them on a logarithmic curve, the completeness and implex rates, then the couples of ancestors already related by blood, with their tie, their common ancestors and the lines going down to them, each name leading to its sheet
- The overview of the tree on « Explore » (`genealogy_statistics()`, `TreeStatistics`): longevity, age at marriage and children per union by century, the first names and surnames most borne, the longest lives
- The reliability of a person's ancestors, generation after generation, from the sources the GEDCOM cites, with the dates to check, see [reliability](#reliability)
- Charts and links of the application (`PersonChartProviderInterface`, `PersonLinkProviderInterface`): prepared, pictured, zipped and listed with the bundle's, see [charts and links of the application](#charts-and-links-of-the-application)
- An index of the surnames (`/noms`) and of the places by first letter under their map (`/lieux`, UiBundle's map), each place with who was born, married or died there
- A search of the people by their names (the other ones included) or id, and of the documents by their name, every word found whatever its accents or case (`/recherche`, `PersonSearch`, `SearchText`)
- A tree around each person on a page of its own (`/arbre/{uid}`), opened from every sheet and the block « My sheet »: three generations of ancestors above, spouses beside, children and grandchildren below, drawn on the server as an SVG (`HourglassLayout`) over the whole width of the page, whole at first then brought nearer like the wheel, opening at its drawn size on the person on a screen lower than 500px (a phone held in landscape), the frame then filling the screen under its zoom buttons, the given names, surname and dates on three lines, each box as wide as its longest text, dates and union included, opening the tree around its person, an arrow above or below where it goes on, laid out with no script nor library
- The ancestor wheel of each person on a page of its own (`/roue-interactive/{uid}`), the one printed (`WheelLayout`) drawn on the server as an SVG over the whole width of the page, whole at first then brought nearer and dragged, opened across the width on the person on a screen lower than 500px, each ancestor opening their own wheel
- A cursor over the interactive tree and wheel going back in time, or played from the first day, the chart growing from its person as their relatives joined the tree, see [history](#history)
- The history of each person on their sheet: what every import added, changed or removed (`HistoryRecorder`, `HistoryEntry`), see [history](#history)
- The whole tree in 3D around a person (`/arbre-3d/{uid}`), opened from every sheet: their ancestors on a cone above, each at the angle of their Sosa number, their descendants below, a generation by level, men as cubes and women as spheres, coloured by the branches of their eight great-grandparents or by sex; every name shown as the camera comes near, a person found by name, a branch singled out, the view moved by the arrows, the tree and its tools put full screen, and the tree laid out again around anyone; drawn in the browser by 3d-force-graph and three.js, which the bundle serves itself (`config/vendor-assets.json`, `bin/vendor-assets.sh`)
- A calendar of the births, marriages and deaths of a known day, every year, for an agenda application to subscribe to (`/agenda/{token}.ics`, `TreeCalendar`)
- Facts (`Fact`): notable facts and stories written on the back office about a person or found by each import (`FactDetector`), kept by their id in the genealogy software, shown on their sheet, offered to UiBundle's « collection » block whole (`genealogy.facts`) or as the date of the latest (`genealogy.facts_latest`)
- News (`NewsItem`): dated lines written on the back office, offered to UiBundle's « collection » block alone (`genealogy.news`) or among the history of the whole tree (`genealogy.history`)
- Block « Search in the tree » (`genealogy_search`) and the members' pages (Explore, surnames, places, search, agenda, documents, missing sources, unions between relatives) offered as targets of menus and cards (`LinkableRouteProviderInterface`)
- MCP tools (ConfigBundle's `McpToolProviderInterface`): the people searched and read, the media listed with their transcriptions and people, the last import, the history of a person and of the whole tree, the ties between accounts and sheets read and written, the facts listed, read, added, written and hidden, the news listed, read, added and written, the documents and the saves read
- The media files served to members from a folder outside the public one, their thumbnails drawn once by Imagick and kept under the fingerprint of their file, see [media and thumbnails](#media-and-thumbnails)
- The documents of the media folder browsed by folder and searched by name or transcription, with their transcription and people, and the saves of the genealogy software downloaded, see [documents](#documents)
- A demo dataset (UiBundle's `DemoFixtureProviderInterface`): a fictional family over four generations, read from `config/demo/tree.ged` the way a real GEDCOM is imported
- Block « Missing sources » (`genealogy_missing_sources`): the civil records the member's own ancestors still miss, the nearest generation at a time, as cards and a form to tell what one knows, see [missing sources](#missing-sources)
- Six back-office screens contributed to the EasyAdmin dashboard (`MenuProviderInterface`): the GEDCOM sent with the last imports beside it, the facts, the news, the records searched for in vain, the checks of the tree, and the accounts tied to their sheets
- The checks of the tree, see [checks of the tree](#checks-of-the-tree): the people who may be one, found after each import and answered one person or two, and the dates that cannot be
- Guided projects (`GuidedProjectProviderInterface`): importing the tree, tying an account to its sheet, writing a fact, announcing a news, checking the tree, preparing everything again after an update
- Its own `genealogy` translation catalogue, in English, French, Spanish, Italian, German, Portuguese, Dutch, Swedish, Norwegian, Finnish, Danish, Polish, Greek, Romanian, Czech, Slovak, Hungarian, Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic
- **A skill for coding agents**, shipped in the package and read straight from `vendor/` — see [AI agent skills](#ai-agent-skills)

---

## Requirements

- PHP >= 8.4, Symfony 8
- [c975L/CoreBundle](https://github.com/975L/CoreBundle) — ConfigBundle and UiBundle in one package: the dashboard, the configuration, the user accounts, the PDF engine
- The `zip` extension, to read a GEDZIP and to hand over a person's PDF in one zip
- The `imagick` extension for the thumbnails (with Ghostscript for those of PDF files): without it, the pages show the titles alone

---

## Installation

### Download

```bash
composer require c975l/genealogy-bundle
```

### Run migrations

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The tables: `genealogy_person`, `genealogy_family`, `genealogy_event`, `genealogy_place`, `genealogy_media`, `genealogy_person_media`, `genealogy_family_media`, `genealogy_import_log`, `genealogy_account`, `genealogy_fact` and `genealogy_news_item`.

### Routes

The members' pages are attribute routes, imported once:

```yaml
# config/routes/c975l_genealogy.yaml
c975_l_genealogy:
    resource: "@c975LGenealogyBundle/src/Controller/"
    type: attribute
```

The back-office screens under `src/Controller/Management/` carry `#[AdminRoute]`, read by EasyAdmin alone: this import does not declare them a second time.

### Nothing to register by hand

The bundle is auto-configured: its back-office screen, guided project and configuration key are picked up by CoreBundle.

---

## Importing the tree

Export the tree as GEDCOM 5.5.1 from any genealogy software, then send it one of three ways, all ending in the same import:

- the back office (Genealogy › Tree (GEDCOM)), or the console `php bin/console c975l:genealogy:import path/to/tree.ged`;
- by FTP into `private/medias/genealogy/inbox/`: `c975l:genealogy:prepare`, scheduled every ten minutes (`GenealogyMaintenanceTaskProvider`), imports the latest `.ged` or `.zip` dropped there once left untouched for two minutes (a file still arriving is never read half written), then removes it with the older ones, a file arrived meanwhile kept for the next run; a file it refuses is set aside as `.refused`;
- the MCP tool `genealogy_import` (`site-role-admin`), the file given whole as text.

Once a new tree is imported, whichever way, the same `c975l:genealogy:prepare` (doing nothing until the next drop or import, never twice at once) draws the missing thumbnails, the charts being drawn when first opened; each pass removes the charts drawn before the last import (`ChartStore::purge()`) and the previews once drawn per person in `thumbnails`, a picture of each kind showing since, with every drawing of a kind no longer drawn and the folders of the documents the bundle no longer draws that no application claims (`DrawingFolders::retired()`), and a pass that succeeds removes the steps a drawing stopped midway left aside, `.tmp` files older than an hour (`ChartStore::sweep()`, `ThumbnailStore::sweep()`); `--all` runs the same pass by hand without waiting for an import: run it once after any update of the bundle that changes how a sheet or a chart is drawn (its ChangeLog says so), which first drops what the pages kept of the tree in the application cache (it outlives a deployment, `var/share`), each chart then drawn again when next opened (`php bin/console c975l:genealogy:prepare --all`). `c975l:genealogy:books --locale=fr` draws ahead every PDF of every person in one language of the site, the members' people first, for a site wanting none drawn on a click (about six seconds a person); it is never run by the preparation. The same pass is asked from the dashboard tile « Prepare everything again » (Maintenance, administrators) or the MCP tool `genealogy_prepare`: both only ask it of the next scheduled run (`PreparationRequest`), within ten minutes, so that a second click changes nothing and nothing is ever drawn beside a running preparation; the tile shows « Preparation asked » until that run takes it. Both are kept in `private/medias/genealogy/thumbnails` and `prints`, declared to the backups with the GEDCOM, the media and the saves. `PrivateFoldersCacheWarmer` brings the folders named in French before v1.16.0 (`livres`, `vignettes`, `sauvegardes`) to these names when the container is built, with the setting `genealogy-exports-folder`, and moves the drawings kept side by side before v1.20.0 to the sub-folder of their kind.

The media files the GEDCOM points to go into the media folder (`private/medias/genealogy/medias` by default), sent by FTP, or carried with it in a GEDZIP (the zip GEDCOM 7 defines: `gedcom.ged` and its media), accepted wherever a GEDCOM is (back office, inbox, console): `GedzipReader` writes each picture, document, sound, video or transcription where its media will look for it once the GEDCOM is imported (a refused GEDZIP writes nothing, a GEDCOM over 128 MB or nested deeper than 99 levels being refused), a file of the same size and checksum left alone, nothing else and nothing outside that folder. A relative media path is kept whole, an absolute one from the `genealogy-media-root` folder on; the folders need not be those of the GEDCOM: after each import `MediaMatcher` ties a media whose path leads nowhere to the file bearing its name (whatever its case or the way its accents are composed) in any sub-folder, the last folders both paths share telling two files of one name apart. A file two media claim as closely, or a media two files answer as closely, is left alone rather than guessed, and a media written as an address on the web takes the file of its name only when no other claims it. The media left without a file are listed once the import is over (back office, `c975l:genealogy:import -v`, `missing` of the MCP tool, `ImportReport::$missing`), an address on the web being none of them; the same GEDCOM sent again after its files ties them too.

A file may end with the ids of its people (`SampleJohn-BirthRecord-I1.jpg`, `SampleJohn-ExampleMary-Marriage-Verso-I1-I2.jpg`), as the documents the site draws do: a former name without them still opens it (`MediaFiles::resolve()`), in a block as in an address kept, and its pages still share one transcription.

The file is imported from a copy of its own, then kept in `private/medias/genealogy/gedcom/tree.ged` (declared to the backups by `GenealogyBackupPathProvider`): a file that is no GEDCOM or holds nobody is refused, and an import that fails leaves both the database and the file as they were. One import runs at a time (`symfony/lock`). Run without a file, the command imports again the one kept; `--force` imports even a file identical to the last one; a new `genealogy-media-root` counts as a change.

A person keeps its lasting id (`uid`) from one import to the next, even when the software numbers the tree again (a person deleted shifting every id after them, as Geneanet does): each record of the file is paired with one already known (`RecordMatcher`), by the `_UID` the software writes, then by its id with the same names, birth and parents, then by those alone, then by its names with its birth or its parents, a pairing kept only when it is the only one on both sides. What is left is paired by the id alone, then by the nearest names and dates: these pairs are listed under « To check » on the GEDCOM screen (`ImportChecks`, kept on `ImportLog`), each answered as the same person or two different ones, by an administrator there or by the MCP tool `genealogy_import_check_resolve`; two different ones give the person of the file an id of their own, the same one joins back the one the import had replaced. A family is paired by the uids of its spouses. A person the file no longer holds is removed.

Whatever pointed to an id of the software (accounts, facts, history, records not found, reports, invitations, drawings) is moved to the uid by the first import or scheduled `c975l:genealogy:prepare` after the update (`UidBackfill`), a person's id answering for their uid until then, and a former address such as `/personne/I0001` answers 301 to the uid while that id is still in the tree.

### Checks of the tree

The screen « Tree checks » (`management_genealogy_tree_checks`, `site-role-editor`, `TreeCheckController`) and the MCP tools `genealogy_duplicate_list`, `genealogy_duplicate_resolve` and `genealogy_date_issues` (`TreeCheckMcpProvider`) list what the tree may hold wrong, to correct in the genealogy software, the site correcting nothing:

- The people who may be one, found after each import (`Duplicates`, `Duplicate`, table `genealogy_duplicate`, kept by the uids of the pair): the same given names and surname whatever their case, accents and spaces, a compatible sex, births and deaths at most two years apart when both are known, never a parent and their child, nor two children of different couples. Each pair is answered once, « Same person », listed then until it is merged in the software and the next import removes it, or « Two people », never asked again. A pair unanswered that is no longer alike, or whose person left the tree, is removed by the next import. Read in DQL alone, it runs on any database Doctrine reads.
- The dates that cannot be, read from the tree each time (`DateChecks`): death before birth, a life over 110 years, a parent under 14 or a mother over 55 at the birth of a child, a child born after the death of their mother or more than a year after their father's, a union before the birth or after the death of a spouse, each with the child or the spouse it is read against. The reliability page uses the same rules (`AncestorReliability`).

### Where the files are kept

Every file of the tree, the GEDCOM kept and its inbox, the media, the saves, the PDF drawn and their thumbnails, lives in a folder of `private/medias/genealogy` that the services ask `TreeFoldersInterface::get()` for (`gedcom`, `inbox`, `medias`, `exports`, `prints`, `thumbnails`) at the time they read or write it. A site holding several trees aliases this interface to a service of its own, returning the folders of the tree being read, and gives `cache.app.taggable` a scope per tree, the bundle's cache keys naming none; `genealogy-media-folder` and `genealogy-exports-folder` follow it while they are left empty or at their default. The backups declared by `GenealogyBackupPathProvider` stay those of the default folders. The import and preparation locks, and the whole preparation asked from the back office, are keyed by the `gedcom` folder, so that two trees are imported or prepared at the same time.

The services read the tree through the `c975l_genealogy.entity_manager` alias, the application's entity manager by default. A site keeping each tree in a database of its own maps the bundle's entities to a second entity manager and points the alias to it in its `config/services.yaml` (`c975l_genealogy.entity_manager: '@doctrine.orm.family_entity_manager'`); the repositories follow the mapping on their own, and the application's accounts are still read through its default entity manager. The services keeping what they read of the tree implement `TreeStateInterface` (tag `c975l.genealogy.tree_state`, a `ResetInterface` forgotten between two requests of a worker); a site switching to another tree within one process, a command run for each tree in turn, calls `TreeStateResetter::reset()` when it switches, and tags its own services keeping tree data the same way.

## History

Each import compares the file to the one kept from the import before and records what differs (`HistoryRecorder`, entity `HistoryEntry`, table `genealogy_history`): people and families arriving or leaving, and for each the names, the couple, the parents, the events and the notes on them, the media, the sources and the notes added, corrected or removed, with the value before and after, and the transcription of the media. Two files are compared, never the database, so that a new version of the bundle reading more of the same file tells nothing; an event corrected is one change, not one removed and another added. The entries are kept under the ids of the genealogy software and outlive what they tell of.

The history starts by itself with the first import after the update, the same file being read once more for it. What the tree already held is then told as added:

- on the day the file gives, when the software exports it (the day a media or an event was created, or that of its person when later, the software not telling when it was attached): `CREA` as GEDCOM 7 writes it on a record, or `_CREA` on a person, a family or a media and under an event or a citation, each with a `DATE`;
- otherwise at the latest on the day the record was last changed (`CHAN`), the page saying so (« By 5 May 2024 »).

A later file giving more of these days sets those still unknown, and moves back the arrival of a person or a family the file says was created earlier: two records merged in the software that keeps the later one, an export script then telling the earliest creation of what it holds. Gramps exports none of them, though it holds them: an export script of one's own may write `_CREA` from its handles.

The sheet shows the history under the documents, each date in a column beside what it brought, the latest day first and none folded, a document added or transcribed leading to its page (`genealogy_history_documents(days)`), a note (of the person or of an event) or a transcription by its latest version alone, one removed without its words (kept for the MCP tool). The history of the whole tree (`TreeHistory::days()`) is offered to UiBundle's « collection » block, source `genealogy.history`, for a members' page as it names the people of the tree: one item a day, the latest first, its date in a column beside what it brought, a day known exactly and one known as an upper bound merged under the date alone, the news written that day, then the people added, the sheets completed or corrected (a union's change counting for both spouses) and the people removed, each group folded under its count and linked to the sheets, and the photos and documents added counted; the items are cached under the tags of the tree and of the news. The cursor of the interactive tree and wheel (`public/js/cursor.js`, reading the `data-added` the function `genealogy_arrival(people)` writes) appears once the history knows at least two days of arrival among the people drawn; those whose day is unknown are shown all along. A chart grows from its person: each thing it draws appears once the last of the people leading from it to that person joined the tree (`AncestorTree::line()`, the `line` of each box, link and union of `HourglassLayout`), a relative added before the person waiting for them. Nothing is ever restored from the history: the tree is changed in the software.

## What is read

| GEDCOM | Kept |
| --- | --- |
| `INDI` | the first `NAME` (`GIVN`/`SURN`, or `Given /Surname/`), the following ones with their `TYPE` and the `NICK` and `_RUFNAME` of any as other names, those repeating the first left out, `SEX`, the events of a life (Gramps' `_MILT` and `_MDCL` and `PROP` among them), `NOTE`, `SOUR`, `OBJE` (those of its events and citations too, a civil record tied to the event it tells, see below), `WWW` (http(s) only), `ASSO` with its `RELA`, the first `FAMC` |
| `FAM` | `HUSB`, `WIFE`, `CHIL`, the events of a union, `SOUR`, `OBJE` |
| Events | `DATE`, `PLAC` and its `MAP`, `ADDR` (`ADR1` to `ADR3` and `POST` as the address, `CITY` and `CTRY` as the place when no `PLAC` names one, its lines otherwise), their value, after the `TYPE` of a custom `EVEN`, `FACT`, `_MILT` or `_MDCL` (« Prize : First of the class »), their `SOUR` and `NOTE`; a residence (`RESI`) no value, its `TYPE` standing for its address when it writes none; a residence naming neither place, address, source nor note, and a `FACT` whose value is the id of a person (a merge noted by the software), are left out |
| `OBJE` | `FILE` from the media folder on, `TITL`, `NOTE`; written inside a record instead of pointed to (`1 OBJE` then `2 FILE`), a media of its own for each file, whose id is drawn from the path written, the same from one import to the next as long as that path is (`GedcomParser`) |
| `SOUR` | the record: `TITL`, `PUBL`, `NOTE` (`Source`); a citation pointing to it: its `PAGE` and `NOTE`, kept on the person, family or event citing it |
| `NOTE` | read where a record points to it |
| `HEAD`, `SUBM`, `SUBN`, `TRLR` | never |

Each civil record is tied to the event it tells (`EventRecords`), as a citation without a source: first those the software attaches to the event itself, then those whose file names the record and ends with the ids of its people (`SampleJohn-BirthRecord-I1.jpg`, `SampleJohn-ExampleMary-MarriageRecord-I1-I2.jpg`), wherever they are attached. The record of the event and of its people comes first among the citations: the tick of the date leads to it, the sheet lists it under the event, and it counts as a proof for the missing sources and the reliability.

The media folder is named by `genealogy-media-root` (`Medias` by default): `/home/me/tree/Medias/Photos/a.jpg` is kept as `Photos/a.jpg`.

---

## Members' pages

| Route | Path | What |
| --- | --- | --- |
| `genealogy_person` | `/personne/{uid}` | a person's sheet: life span, occupations and other names, life with its notes and sources, notes, parents, grandparents, brothers and sisters, unions and their children, grandchildren, records, the links to the wheel, the printed trees and the interactive tree, to the kinship and, when the person has ancestors, to their map |
| `genealogy_my_sheet` | `/ma-fiche` | the member's own sheet, for a menu link: their sheet once tied, the search of the block « My sheet » otherwise or with `?changer=1` |
| `genealogy_claim` | `/qui-suis-je` (POST) | the member says who they are from « My sheet », then lands on their sheet |
| `genealogy_tree` | `/arbre/{uid}` | the tree around the person as an SVG over the whole width of the page, whole at first in a frame leaving its tools in sight (`--genealogy-chart-height`, 70vh), then zoomed by the wheel of the mouse, two fingers or its buttons (`public/js/zoom.js`) and moved by dragging it, gone back through by the cursor of its [history](#history), each box opening the tree around its own person and coloured as everywhere (`BranchPalette`: the ancestors by branch, the descendants by child), the union dates of each couple shown, a tick before a birth or marriage and after a death or divorce a record attests leading to its scan, linked from every sheet and the block « My sheet » |
| `genealogy_wheel` | `/roue-interactive/{uid}` | the ancestor wheel of the person as an SVG, over the whole width of the page, whole at first in the same frame as the tree, then zoomed by the wheel of the mouse, two fingers or its buttons and dragged (`public/js/zoom.js`), each ancestor opening their own wheel and the centre the sheet, a tick before a birth and after a death a record attests leading to its scan, linked from the documents of the sheet |
| `genealogy_tree_3d` | `/arbre-3d/{uid}` | the whole tree in 3D around the person, drawn in the browser (`public/js/tree-3d.js`), linked from the documents of the sheet |
| `genealogy_tree_3d_data` | `/arbre-3d.json` | every person and family the 3D tree lays out (`TreeGraph`), kept until the next import, answered « not modified » while the tree is the same |
| `genealogy_surnames`, `genealogy_surname` | `/noms`, `/noms/{surname}` | every surname by its first letter, then the people bearing one |
| `genealogy_places`, `genealogy_place` | `/lieux`, `/lieu/{id}` | the located places on UiBundle's map then their list, and what happened in one place, linked from the sheets |
| `genealogy_search` | `/recherche?q=` | the people whose names (the other ones included) or id hold every word given, 100 at most, under the search field proposing them as the member types |
| `genealogy_explore` | `/explorer` | the search, the letters of the surnames, the map and the letters of the places, and the overview of the tree on one page |
| `genealogy_kinship` | `/parente/{uid}?avec=` | the kinship of the person with another (`avec`), the member by default once tied to someone else, chosen by the search otherwise |
| `genealogy_ancestor_map` | `/carte/{uid}` | the birthplaces of the person's ancestors on the map, then generation after generation |
| `genealogy_ancestor_pin` | `/carte/repere/{generation}.svg` | the marker of a generation, in its colour and bearing its number, kept a week by the browser |
| `genealogy_ancestor_implexes` | `/ancetres/{uid}/implexes` | the PDF of how far the person's ancestors fold onto themselves, generation after generation, and the couples of relatives it comes from, each name leading to its sheet; 404 for someone without a parent |

They all need `ROLE_USER`. A sheet depends on the tree alone and is cached per person and language under the `genealogy_tree` tag, dropped by the next import (`TreeCacheInvalidator`); the block « My sheet » depends on the member and is never cached.

The block « My sheet » (`genealogy_me`, placed on the home page for instance) or the menu link `genealogy_my_sheet` (`/ma-fiche`, drawing the same search on a page of its own) leads a member to their sheet once their account is tied to who they are in the tree. A member not tied yet searches their name there (`?qui=`) and picks their sheet (`genealogy_claim`, a POST with its CSRF token), then lands on it. A member not found in the tree is offered the site's contact page when `genealogy-contact-url` holds its address. The block, and the member's own sheet, say which sheet the account is tied to, with « Not you? Change » (`?changer=1`) bringing the same search back to pick another; an administrator can still set or change the tie on the back office (Genealogy › Accounts and sheets). On a private site, check CoreBundle's `site-registration-approval` so that every account is approved first. The tie is kept by the account's id and the person's id in the genealogy software, so a new import keeps it; it is erased when the account is anonymized or deleted.

An administrator also finds « Invite by email » (`genealogy_invitation_url()`) on the sheet of a living person no account is tied to: it opens CoreBundle's invitation screen with the person filled in, and the relative entering by the link, valid 7 days, has their account created, approved and tied to that sheet, where they land (`PersonInvitationTarget`, the `genealogy_person` target of `InvitationTargetInterface`). Living means no death recorded and no birth more than 110 years old.

A discreet « report a problem » fold closes a sheet, for a member to tell a wrong date or a mixed-up relative: sheets are offered to UiBundle's visitor reports as `person` (`PersonReportTargetProvider`), keyed by the uid, open by default, an administrator closing them on *Report settings* (the site's `ui-enable-reports` switch on as well). A report is taken from members only, as the sheet is read, and names the person with their xref.

Each import dispatches `TreeImportedEvent` (`GedcomStore::replace()`, whichever way the file came), carrying its `ImportReport` and the mark of the history noted before it, so that an application tells its members what changed (`TreeHistory::changedAfter()`, which leaves out those who only lost a photo or a document, `FamilyCircle`); the bundle sends no email itself.

---

## Ancestor wheel

A vector PDF drawn by the bundle from any person, without a PDF library (`WheelPdf`): each ancestor gets an angle proportional to the branches known above them, weighted by 0.85 per generation; each grandparent has its own colour and lines separate the branches. The text never goes below about 6 pt once printed. It is written in Helvetica, or, as in every chart, in the DejaVu Sans that Dompdf ships as soon as a text holds a letter Helvetica lacks (Polish, Greek, Cyrillic…), only the letters used being embedded (`EmbeddedFont`). Each ancestor's name leads to their sheet once the PDF is read on screen. A green tick before a birth and after a death tells that a record attests it and leads to its document page, as on the [printed trees](#printed-trees) (`WheelLayout::of()` given `EventActs::url()`, `WheelTick`).

| Route | Path | What |
| --- | --- | --- |
| `genealogy_chart_wheel` | `/roue/{uid}` | one A4 page when the wheel holds there with its smallest text at 1.6 mm (about 4.5 pt) at least, reduced only as much as needed; otherwise one poster page at actual size, cropped to the drawing |
| `genealogy_chart_wheel_sheets` | `/roue/{uid}/a4` | only for a wheel too large for one A4 page (its button left out otherwise, `genealogy_chart_needs_sheets(person, 'roue')`, `genealogy_wheel_needs_sheets()` kept as its alias): overlapping A4 sheets with an assembly plan, portrait or landscape whichever needs fewer sheets, trimmed top and left, grey glue strips |

Both need `ROLE_USER` and are kept as PDF (`ChartStore`, `private/medias/genealogy/prints/wheel/{uid}-{locale}-…` and `wheel-a4/{uid}-{locale}-…`, one sub-folder per kind, `DrawingFolders`), one per language, named after the last import: drawn the first time they are asked for in the reader's language, the previous one removed, a spinning ring showing on the button meanwhile (`public/js/charts.js`); « Download every PDF » first asks each PDF of the list without its body (`HEAD`), drawing those missing one by one under a progress bar, then downloads the zip gathering them. The sheet shows them in two groups (`person/_documents.html.twig`): the PDF to download, those of the application first, then the wheel, the trees and the implexes of the ancestors, each with the day it was drawn between its picture and its button (`genealogy_pdf_dates()`, `ChartStore::drawn()`), « Created on click » until then, a mention the list removes once it drew the PDF; an application following the downloads of its members overrides the template to include it with `downloads` (kind => `{date, current}`, null when nothing is followed), each tile then telling the day its PDF was last downloaded and whether it is up to date or the tree changed since (`person/_tile_date.html.twig`), and `notice`, a line shown under the zip, then what is seen on the site, the interactive tree, the 3D tree and the map of the ancestors. Each tile (`person/_tile_button.html.twig`, two in a row on a phone) lays the sign of its format on the bottom right corner of its picture, a PDF or an eye for what is seen on the site, the sign going in the button when there is no picture, as for the zip of « Download every PDF »; the picture is that of its kind, the same for everyone (`public/images/charts/{kind}.svg`, abstract and without words, so one serves every language); that of a chart of the application is the asset its `PersonChart::$image` names, none otherwise. The texts are written in WinAnsi (standard Helvetica): French and Spanish accents, quotes, dashes, « × » and « · » pass, nothing outside Latin-1.

### Printed trees

Vector PDF drawn sideways by the bundle (`TreeLayout`, `TreePdf`), a generation per column: all the ancestors of a person to their right, all their descendants to their right, or both as an hourglass, the ancestors then on the left. Each box holds the given names and surname, the dates, the id (xref) of the person, the marriage and divorce dates of an ancestor couple on the father's box, and each spouse of a descendant in a box of their own under them, with their dates, their id and the dates of the union, a descendant with several couples drawn once per couple, each couple leading to its own children (the person's own boxes joined by a bar on the ancestors' side of an hourglass); an ancestor coloured as on the wheel, a descendant by sex. A green tick before a birth or a marriage and after a death or a divorce tells that a record attests it, a citation of its event carrying the scan of the record (`EventActs`), and leads to its document page once the PDF is read on screen (a link annotation, on the posters and the A4 sheets alike); a date no record attests has none. Each name leads to the person's sheet the same way. Each branch is moved up as close as its generations allow to the branches above it. Someone met again by another branch (implex) is drawn alone the second time, with their id, saying they are already in the tree, or saying their descendants are shown elsewhere in the tree. The wheel, the trees, the book and the reliability page name each ancestor by their id rather than by a Sosa number, which changes with the person a chart starts from.

A person is written the same way everywhere: their name as `Person::getFullName()` gives it, given names then surname in capitals (« Louis MARTIN »), followed by their life span and their id (« 31/01/1970 – 2044 · I0001 », `EventActs::details()`, the `genealogy_details` filter). The pages write it with the anonymous component `c975LGenealogy:Person:Name` (`{{ component('c975LGenealogy:Person:Name', {person: someone}) }}`, `href` to lead elsewhere than the sheet, `false` for no link), the book as « Louis MARTIN (31/01/1970 – 2044 · I0001) », the printed and interactive trees on two lines, the wheel its own way with the same pieces, all the given names before the first alone in a narrow sector. A death known without the birth reads « ? – 1850 » everywhere. An event is written by the anonymous component `c975LGenealogy:Event:Line` (« Mariage · 01/07/2000 · place · address · value », `link: false` for the place unlinked as in the book, `place: false` to leave it out on the place's own page), the dates of a union by `c975LGenealogy:Union:Dates` (« × 01/07/2000 – 22/10/2005 », a ✓ leading to the record attesting the marriage or the divorce, as on the interactive tree).

Every date of a life or of a union, on the trees, the wheel, the pages and over MCP, is written DD/MM/YYYY, MM/YYYY or as its year, as far as it is known, an approximate or bounded date marked in short in the reader's language (« v. 1850 », « av. 1850 », « ap. 1850 », « 1850/1860 », the `date_short.*` keys) (`EventActs::format()`, the birth and death kept on `Person` at import so that a list reads them without a query: a tree imported before 1.4.0 shows the years alone until `c975l:genealogy:import --force` imports its GEDCOM again). A printed tree cuts only the text after the dates to its box; the wheel writes them in full where they hold at a readable size, the years otherwise, their mark kept; the interactive tree widens its boxes to them; a list keeps them on one line.

| Route | Path | What |
| --- | --- | --- |
| `genealogy_chart_tree` | `/arbre-pdf/{ascendants\|descendants\|sablier}/{uid}` | one A4 page when the tree holds there with its smallest text at 1.6 mm at least, one poster page at actual size otherwise |
| `genealogy_chart_tree_sheets` | `/arbre-pdf/{ascendants\|descendants\|sablier}/{uid}/a4` | only for a tree too large for one A4 page (`genealogy_chart_needs_sheets(person, kind)`): overlapping A4 sheets with their assembly plan, as for the wheel, the columns past Z named AA, AB… |

Both need `ROLE_USER`, are kept by `ChartStore` beside the wheels (`{uid}-{locale}-…`, in the English sub-folder `DrawingFolders` gives each kind) until the next import, drawn when first opened. The wheel and the trees share `SheetPrinter`, which prints any `ChartDrawing` on one page, one poster or A4 sheets. Every page of a PDF the bundle draws ends with a footer (`PdfFooter`, key `chart.footer`): the name of the file (`DocumentName`), the page and the page count, the day and time it was drawn (`%date%`, at the hour of `site-timezone`, named after it), and "generated by" the site's logo and the `site-name` of the configuration, both leading to `site-url`, `c975L/GenealogyBundle` when it is empty (the logo is the `logo` graphic of the media library, an SVG one needing `ext-imagick` in the charts, and the footer goes without it otherwise; `PdfFooter::text()` leaves it as `{logo}`, for `SheetPrinter` or the PDF generator to draw); `SheetPrinter::poster()` and `sheets()` take that name, a sheet printing it in its left margin, and the HTML PDFs (cover sheet, implexes) hand it to the `footer` option of UiBundle's PDF generator.

Every PDF about a person carries a QR code leading to their page, at the address given by `PersonUrlProviderInterface` (see [Cover sheet](#cover-sheet)), or to the document itself once an application says where it opens (see [Look and address of the PDFs](#look-and-address-of-the-pdfs)), clickable too: 16 mm at the bottom right of a page or a poster whatever the scale of the chart, on the assembly plan and in the corner of the last sheet for the A4 sheets, at the top right of the implexes of the ancestors, the chart of a union leading to its first spouse. The id of that person in the genealogy software (`I0027`) is written in bold under the code, on the right where it is read when leafing through a binder, reduced to the width of the code on a chart when longer. It is the first id the person had (`Person::getReference()`), kept when a later import numbers them otherwise, so that a printed sheet still finds them: the addresses, the search, the MCP tools and `c975l:genealogy:cover-sheets` take that id first (`PersonRepository::named()`), the one of the last import otherwise. A scan named with ids is still read with those of the imported file. `SheetPrinter` prints the code when the `ChartDrawing` holds an address (`url`), and the id when it holds one (`reference`), and `PersonQrCode` draws it, inlined in an HTML PDF by `dataUri()`. An application drawing its own (a logo, a line written under it) aliases `PersonQrCode` to a class extending it: `options()` says how the picture is drawn, `size()` the room it takes on a chart in millimetres, for which the chart makes way, and `name()` what tells it from another, the PDFs kept being drawn again when it changes.

Every PDF of the bundle is compressed (object streams and a cross-reference stream, PDF 1.5), and the wheel, the interactive and printed trees and the 3D tree share the colours of `BranchPalette`: a hue per great-grandparent, cool on the father's side and warm on the mother's, darker for the men, shaded by great-great-grandparent; the descendants take the hue of the child of the person they come from (`BranchPalette::childHues()`, the eldest first), lighter at each generation down.

### Every PDF at once

`genealogy_chart_archive` (`/documents-pdf/{uid}`, `ROLE_USER`), the button above the documents of the sheet, hands over in one zip (`ChartArchive`, PHP's `zip` extension) the charts of the application once drawn, one still to draw being left to its own page, then the wheel and the trees shown on the sheet with their A4 sheets when they need them and the implexes of the ancestors, under the names they open with one by one (`DocumentName`, in the reader's language, the `chart.file_*` keys: `SampleJohn-Wheel-I1.pdf`, `SampleJohn-Wheel-A4-I1.pdf`, `SampleJohn-Roue-A4-I1.pdf` in French, the id last so that a folder of them keeps its alphabetical order), a chart missing drawn on the spot. The zip is written to the system's temporary folder and removed once sent.

### Reliability

`genealogy_reliability` (`/fiabilite/{uid}`, `ROLE_USER`, reached by its address and the MCP tool) lists the ancestors of a person generation after generation, each marked by the GEDCOM alone (`AncestorReliability`): proven when a citation of their sheet, their events, their unions or the events of these carries a scan or the highest certainty (`QUAY 3`), sourced by any other citation, unsourced otherwise. A table gives per generation how many are known out of those possible and the share proven; the dates to check close the page (death before birth, a life over 110 years, a parent under 14 or a mother over 55 at the birth of the child the line goes through, a child born after the death of their mother, or more than a year after their father's). The page is cached until the next import.

### Kinship, ancestor map and statistics

`genealogy_kinship` names the tie of a person to another through their closest common ancestors (`Kinship`), walking up from both people over the whole tree held in memory (`FamilyTree`): the fewest generations each climbs gives the tie (parent and ancestor, child and descendant, brother or sister, half when they share one parent only, uncle or aunt, nephew or niece, cousins by degree with the generations apart), named for the sex of the person in each language, beyond the first generations by a generic name with its figures. The page also gives the civil degree of kinship (the generations of both lines added), the common couple and each line up to them; spouses with no blood tie are named as such, anybody else unrelated. A tie through one common ancestor only, reached by two of their unions, is told as half (`half`, a sentence under the tie beyond half-siblings, who have their own name). A person reached twice by an implex counts by their closest tie. The other person is the one given (`?avec=`), else the member when tied to someone else, else picked by the people search, which leads there (`PersonSearch` with `kinshipOf`).

`genealogy_implexes` (`/implexes`) lists the unions of the tree whose spouses were already related by blood (`Implexes`, the kinship of each husband to his wife), the lowest civil degree first: the tie in a sentence, half or not, its civil degree, its drawing and the records proving it, each union cached on its own (`genealogy_implex_unions()`, `genealogy_implex()`), then, out of the cache, how each spouse is related to the member with the path to them (`lineage/_yours.html.twig`, shared with the sheet and the missing sources). The drawing is laid out once (`ImplexLayout`, through `ImplexDrawing`) and drawn alike as SVG on the page and as PDF: the common couple on top, or the one common ancestor between the spouses of their two unions, the husband's line down the left, the wife's down the right, their union joining them at the bottom, each name leading to the sheet and each date a record attests ticked, the tick leading to the record. The records (`ImplexProofs`) are the marriage of each union of the common ancestors the lines come from, the birth of everybody down each line naming their parents, then the marriage of the spouses, each with its date and « See the record », or told still to find. `genealogy_implex_pdf` (`/implexes/{uid}.pdf`, the union's id) opens the A4 page in the browser (`ImplexPdf`), its title and tie above the drawing and the records below; it is kept by `ChartStore::implex()` until the next import, and a union of strangers answers 404.

`genealogy_ancestor_implexes` counts, from the ancestors numbered the Sosa way (`AncestorTree`, an ancestor reached by several lines holding several numbers), how far a person's ancestors fold onto themselves (`AncestorImplexes`): per generation the places of a full tree (2 to the power of the generation minus one), the numbers known, the different people filling them, the completeness and implex rates and the first and last years of birth known, then the same for the whole tree and the ancestors holding several numbers by their first one, with the couples they come from (`unions`: each couple of ancestors sharing one, once from the nearest generation, its child on the line, its closest tie named by `Kinship::blood()` and the others, all found by `Kinship::ties()`; `MAX_UNIONS` couples and `Kinship::MAX_TIES` ties each at most, the nearest; each spouse being followed up by their shortest line to an ancestor only, a further tie by a longer line may be missing). `ImplexCurve` lays them out on a logarithmic scale where a full tree draws a straight dashed line, the numbers known and the different people as two bars per generation and the implex rate as a curve on a scale of its own, drawn by `lineage/_implex_curve.svg.twig` with its colours as attributes. `AncestorImplexesPdf` draws them on A4 with UiBundle's PDF engine (`lineage/ancestor_implexes.html.twig`): the curve inlined as a picture, its legend, the table of the generations and the couples of relatives, each tie drawn from its common ancestors down to the couple (`lineage/_implex_lines.html.twig`), each name leading to its sheet by an absolute address, the PDF being read away from the site; it is kept by `ChartStore` beside the other charts (`implexes-{uid}-{locale}-…`, the kind `ChartStore::IMPLEXES`), drawn ahead by `c975l:genealogy:books` and for someone with a parent only. The unions page leads the member tied to the tree to their own.

`genealogy_ancestor_map` places the birthplace (birth, else christening or baptism) of every ancestor on UiBundle's map, a point per place telling how many were born there and in which generations, its marker (`genealogy_ancestor_pin`) of the colour and number of the closest of them, then lists the ancestors generation after generation with their place, each generation folded on a line (`<details>`) giving its marker, its title in its colour and how many ancestors are known (`AncestorPlaces::COLORS`, taken in turn). The map draws points only: the list is the content.

The overview of « Explore » (`genealogy_statistics()`) gives the figures of the whole tree worked out in PHP (`TreeStatistics`): people, unions, surnames and the years of birth spanned, the average age at death, the average age of husbands and wives at marriage and the number of children per union of more than one child, all by century of birth, the first names of men and women, the surnames most borne, and the longest lives. A life counts only with both years, neither bounded by « before » or « after », and under 110 years, a marriage age only from 14 on (`AncestorReliability`'s thresholds). The figures are worked out once per import, cached under the tag `genealogy_tree` (`TreeCacheInvalidator::CACHE_TAG`), the MCP tool `genealogy_statistics` reading the same. The pages need `ROLE_USER` and their figures are cached until the next import, per pair, per person or per language.

---

## Facts

A fact (`Fact`, back office › Genealogy › Notable facts, `site-role-editor`) tells something about a person: the name as it is to show, the person's id in the genealogy software, the fact itself, and how they relate to the root of the tree. Written on the site rather than in the genealogy software, it is kept from one import to the next by that id.

Each import also finds facts by itself (`FactDetector`, run once the tree is flushed), told in the site's default language, each named by its rule (`Fact::getRule()`, shown on the screen):

| Rule | Case | Told |
|---|---|---|
| `short_life` | birth and death days both known, 30 days apart at most | « 3 days of life » |
| `unknown_father` | a dead person whose parents are a mother alone (a living one may have a father kept private) | « Father unknown » |
| `abandoned` | a note naming an abandonment, by the words of `label.genealogy_fact_abandoned_keywords` | the note itself |
| `old_father` | a father aged 60 or more at the birth | « Father aged 62 at the birth » |
| `unions` | three unions or more with a known spouse | « 3 unions » |
| `twins` | brothers and sisters of the same couple born the very same day | « Twin brother of … », « Twin sister of … » |
| `centenarian` | a life of 100 years or more, both dates plain | « Centenarian: 100 years » |
| `republican` | a birth in France between 24 November 1793 and 31 December 1805 | « Born under the French Republican calendar: 3 brumaire year XII » |
| `implex` | spouses related by blood up to first cousins (civil degree 4), told on the husband with both named | « Union between blood relatives: the first cousin of … » |

A qualified or partial date (« about », a year alone where a day is needed) tells nothing. A fact found is added once, dated the day its person joined the tree (or today when the history does not know it); the next imports never write it again, so that an editor may complete it, and remove it when the tree no longer bears it out. A fact not worth telling is hidden (`Fact::isHidden()`), not deleted, the next import then leaving it hidden. `RecordMapper::VERSION` was raised for the first import after the update to find them on an unchanged file.

It shows on the person's sheet (« Stories »), unless hidden. A page composed in the back office shows them with UiBundle's « collection » block: `genealogy.facts` for a members' page, `genealogy.facts_latest` (the date alone) for a public one. `FactCacheListener` drops the `genealogy_facts` cache tag at each change.

## News

A news (`NewsItem`, back office › Genealogy › News, `site-role-editor`) is one dated line written on the site, an announcement of what was added to the genealogy or to the site, with an optional link to where it is seen; an import writes none, the history of the tree telling what it brought. A page shows them with UiBundle's « collection » block, source `genealogy.news` alone, or `genealogy.history` among the days of the [history](#history), the latest first; `NewsCacheListener` drops the `genealogy_news` cache tag at each change.

## Home page blocks

The members' home page is composed in the back office from what the bundle offers:

- the block « Search in the tree » (`genealogy_search`), the Live component `c975LGenealogy:PersonSearch` proposing ten people from three characters on and sent to `/recherche`, drawn for members only and never cached (the site keeps `/_components` behind `ROLE_USER`; the component proposes nobody to a visitor not signed in anyway);
- the block « Today in the family » (`genealogy_today`), the births, marriages and deaths of today's date, in one card;
- the block « Missing sources » (`genealogy_missing_sources`), see [missing sources](#missing-sources);
- the blocks « Documents » (`genealogy_documents`), « Featured documents » (`genealogy_featured_documents`) and « Saves and exports » (`genealogy_exports`), see [documents](#documents);
- the members' pages as targets of a card, a button or a menu link: Explore, surnames, places, search, agenda, documents, missing sources (`LinkableRouteProvider`);
- the collection sources `genealogy.history`, `genealogy.news` and `genealogy.facts`, named in the `ui` domain the bundle adds keys to.

## Missing sources

The block « Missing sources » (`genealogy_missing_sources`) asks the members for the civil records still missing among their own ancestors, read from the GEDCOM alone (`MissingSources`): the birth, the death of a person known to be deceased and the marriage of two ancestors, whenever no citation of their events proves them (a scan attached or the highest certainty, `AncestorReliability::proves()`). The person themselves comes first, then their parents, and so on: only the nearest generation still missing a record is listed, as a row of cards (UiBundle's card markup), each leading to every generation under its button « I know something », the next one coming once each record is found, which the next import with its scan brings, or marked as searched for in vain. It changes with every import, its list cached under the tree's tag, and is drawn for a member whose account is tied to the tree only, nothing at all for anybody else or once nothing is missing.

Each card is headed by its people's names, then the record and its full date, and gives its people, each with how they are tied to the member and the way to the path between them (« Your tie: the great-grandfather · see the path », `MissingSources::tie()` naming it as `Kinship` names an ancestor), and its place, read from the GEDCOM. The page `/sources-manquantes` (`genealogy_missing_sources`, `ROLE_USER`, offered to menus and cards) lists every generation still missing records, a section to each, the nearest first, and tells a member whose account is not tied to a sheet yet so. « I know something » opens the form `genealogy_missing_source` (UiBundle's form system, seeded the first time, sent by email through `send_email` with a photo of the record), the record and the member's address filled in. A sheet repeats the cards of its person when they are among the records the reader's ancestors miss, whatever their generation (`#sources-manquantes`).

An editor marks a record searched for in vain through MCP, never from its card where another member may still hold it (`UnfoundRecord`, kept by the id of its person or family and its kind, through imports); the back-office screen « Records not found » keeps a note on each, and deleting a mark asks for the record again.

## Calendar

`/explorer` (`genealogy_explore`, `ROLE_USER`) gathers the ways into the tree on one page: the people search, the letters of the surnames, the map of the places and their letters, each part left out when it holds nothing; the documents have their own page.

### A person's life

« Life », on a sheet, tells everything in the order it was lived (`LifeLine`, read by `genealogy_life()`): the person's own events, those of their unions with whom, the births of their children, and the deaths of their parents, spouses and children while they lived; the birth first, what is undated after what is dated, the death and burial last. The day and month of a birth, marriage or death lead to the agenda, the year aside. Each event stands behind the sign of its family (`Event::GROUPS`: birth °, union ⚭, death †, work, home, military service, health, other) in a disc of its colour, the sign and the text telling it without a legend; a custom event (`EVEN`, `FACT`) is named by its type (`Event::getType()`, « Civil baptism », « Separation »), the types Gramps writes in English for its own kinds translated (`GenealogyExtension::GRAMPS_TYPES`, keys `event_type.*`), and the caption Gramps writes from the type and the names (« Civil baptism MARTIN, Jean ») is dropped; a couple's residence Gramps writes as a custom event is a residence. Under the life, « The same day » lists the births, marriages and deaths of the others on the day and month the person was born, whatever the year, linked to their sheets and to the agenda (`genealogy_same_day(person)`).

Under each event, the sources it is read in, each once: the name of the act leads to its page, scan and transcription, and every web address held by the source or the page cited is linked beside it. A source of the person or of a union that no event gives closes the section as « Other sources »; a relative's event shows only the sources shared with the person, the others being on that relative's own sheet.

The events are coloured by their family, on the sheets, the places, the agenda and the block of the day (class `genealogy-event--<family>`): births (`--genealogy-birth`), unions (`--genealogy-union`), deaths (`--genealogy-death`), work (`--genealogy-work`), home (`--genealogy-home`), military service (`--genealogy-military`), health (`--genealogy-health`) and the others (`--genealogy-other`), custom properties a site overrides in its own stylesheet.

After the others born, married or dead on the same day, « Namesakes » lists the people named like the person (`Homonyms`), each leading to their sheet and, by what they are to the person (« the first cousin »), to the path between them: those of the same surname sharing any given name, the same first one before the others, then their ancestors of the same first given name whatever the surname, the nearest first. Accents and case are ignored, a compound name (« Jean-Baptiste ») is one name, and someone in both lists is told among the ancestors only.

`/agenda` (`genealogy_agenda`, `ROLE_USER`) lays the births, marriages and deaths out as a month calendar (`AgendaView`, weeks from Monday, every event of a day shown, the day a card opening a dialog (UiBundle's `Dialog`) where each event stands behind the sign it has on a sheet, its people leading to their sheets, its place and the years since under them), at the month of the date given (`?date=YYYY-MM-DD`, today by default; `?mois=N` still opens that month; `?jour=MM-DD` opens this year's month on that day, marked, where the dates of the sheets lead). The grid is styled by the bundle's own stylesheet (`StylesheetProvider`, `public/css/styles.min.css` from `sass/`): a phone reads the days holding events as a list. Under it, the address to subscribe to with the steps to add it on an iPhone, an Android phone (Google Calendar), Outlook, a Mac or Thunderbird (keys `label.genealogy_agenda_*`, a step parted from the next by ` | `). The block « Today in the family » (`genealogy_today`) puts those of today's date on a page, for members only, nothing at all on a day without any, with a button to the agenda.

`/agenda/{token}.ics` (`genealogy_calendar`) answers the token set in `genealogy-calendar-token`, compared in constant time; empty, it publishes nothing. The token is read through `CalendarTokenInterface`: a site holding several trees aliases it to a service of its own, giving the token of the tree being read. An agenda application such as Google Calendar subscribes to that address: every birth, marriage and death of a known day comes back each year, « Birth Louis MARTIN (1950) », with its place and the addresses of the sheets it concerns, given by `PersonUrlProviderInterface` (see [Cover sheet](#cover-sheet)).

## MCP tools

| Tool | What | Role |
| --- | --- | --- |
| `genealogy_person_search` | the people whose names (the other ones included) or id hold every word | `site-role-editor` |
| `genealogy_reliability` | the ancestors of a person by generation with their level (proven, sourced, unsourced), the counts per generation and the dates to check | `site-role-editor` |
| `genealogy_agenda` | the births, marriages and deaths of a month (1-12) of any year, or of one day of it, with their people | `site-role-editor` |
| `genealogy_person_get` | a person, found by its uid or its id in the software: other names, events with their notes, parents, unions and children, notes, media and transcriptions | `site-role-editor` |
| `genealogy_surname_list`, `genealogy_place_list` | the surnames with their counts, the places with their coordinates and events | `site-role-editor` |
| `genealogy_media_list` | the media, 50 a page, with their transcription and the people they are attached to, or only those not transcribed yet | `site-role-editor` |
| `genealogy_import_status` | when the tree was last imported and what it holds | `site-role-editor` |
| `genealogy_account_list`, `genealogy_account_set` | the accounts tied to their sheets, and a tie set | `site-role-admin` |
| `genealogy_import` | a GEDCOM given as text imported as on the back office | `site-role-admin` |
| `genealogy_duplicate_list`, `genealogy_duplicate_resolve`, `genealogy_date_issues` | the people who may be one, those waiting for an answer first, one pair answered as the same person or two, and the dates that cannot be with the child or spouse they are read against (`TreeCheckMcpProvider`) | `site-role-editor` |
| `genealogy_import_checks`, `genealogy_import_check_resolve` | the pairs the imports made by the id alone or the nearest names, still to check, and one answered as the same person or two different ones | `site-role-admin` |
| `genealogy_kinship`, `genealogy_homonyms`, `genealogy_implexes`, `genealogy_ancestor_implexes`, `genealogy_ancestor_places`, `genealogy_statistics` | the kinship of two people with its common ancestors and lines, the namesakes of a person with their kinship, the unions of spouses already related by blood, how far a person's ancestors fold onto themselves by generation with the ancestors holding several Sosa numbers and the couples of relatives they come from, the birthplaces of a person's ancestors by generation, the figures of the tree (`LineageMcpProvider`) | `site-role-editor` |
| `genealogy_person_documents` | the addresses of a person's page, charts of the application, wheel, trees and their A4 sheets when needed, implexes of their ancestors, interactive tree and wheel, 3D tree, map of their ancestors, links of the application, and zip of all their PDF, as the buttons of the sheet, with when each PDF already drawn was (`PrintMcpProvider`, `ChartCatalog`, `ChartStore::drawn()`) | `site-role-editor` |
| `genealogy_history` | what the imports added to a person and to their unions, changed or removed, day after day (`HistoryMcpProvider`, `TreeHistory`) | `site-role-editor` |
| `genealogy_history_days` | what the imports did to the whole tree, day after day: people added, sheets changed, people removed, documents added | `site-role-editor` |
| `genealogy_prepare` | the whole preparation asked for the next scheduled run, as `c975l:genealogy:prepare --all` (`PreparationRequest`), with whether one is running | `site-role-admin` |
| `missing_source_list`, `missing_source_unfound_list`, `missing_source_unfound_mark`, `missing_source_unfound_remove` | the records a generation of a person still misses, the nearest unless one is given, with the tie of their people and the count of every generation, and the records searched for in vain, listed, marked with a note and asked for again (`MissingSourceMcpProvider`) | `site-role-editor` |
| `fact_list`, `fact_get`, `fact_create`, `fact_edit` | the facts, hidden ones included, with the rule of the import that found them, listed, read, added, written and hidden; deleting stays a human's | `site-role-editor` |
| `news_list`, `news_get`, `news_create`, `news_edit` | the news, listed, read, added, written; deleting stays a human's | `site-role-editor` |
| `genealogy_document_list`, `genealogy_document_get`, `genealogy_export_list` | the folders of documents, their documents or those a name finds, a document with its transcription, the saves | `site-role-editor` |

The tree itself is never written by a tool: a correction goes into the genealogy software, then a new import. Nor are the documents: a file is added on the server.

## Media and thumbnails

The media files stay where the server keeps them, outside the public folder: `genealogy-media-folder` (relative to the project, or absolute, `private/medias/genealogy/medias` by default) holds what the GEDCOM paths point to (`Photos/a.jpg`), and `MediaFiles` resolves a path under it and nowhere else. This setting and `genealogy-exports-folder` are restricted to `ROLE_SUPER_ADMIN`, naming a folder of the server.

| Route | Path | What |
| --- | --- | --- |
| `genealogy_media_file` | `/document/{path}` | a media file opened by a member (`ROLE_USER`), kept privately by their browser for an hour |
| `genealogy_media_thumbnail` | `/vignette/{path}` | its thumbnail, behind the signature `genealogy_thumbnail_url()` puts on the page rather than the session, so that a page of many thumbnails does not load the member once for each |

A thumbnail (`ThumbnailStore`) is a WebP 400 pixels wide for the pages, and a JPEG beside it for the PDF written from HTML (`ThumbnailStore::FOR_BOOK`, WeasyPrint writing a WebP into a PDF as raw pixels), the first page of a PDF or the picture turned upright, named after the fingerprint of its file (path, size, date): drawn the first time it is asked for, served as it is afterwards, drawn again under another name once the file changes. `bin/console c975l:genealogy:thumbnails` draws ahead the missing ones, those of the media of the tree and of the [documents](#documents), and removes those neither leads to any more, the JPEG ones drawn before the WebP ones included: run it after an import or after files are added.

## Documents

Members browse the media folder itself, whether or not the GEDCOM names its files: every document (a picture or a PDF, an svg never) is reached folder by folder, whatever its depth (`DocumentLibrary`). A folder is named by its path in the media folder (`Export/Records`), and the documents outside any folder stand in « Outside any folder », named `-` (`DocumentLibrary::ROOT`), a name no folder right under the media folder may then bear. A folder or a file starting with a dot, a symbolic link to a folder and the thumbnails another tool drew (`Thumbnails/Records/item-1.jpg.webp` beside `Records/item-1.jpg`) are left out. `folders()` gives the folders holding documents themselves, `children()` those right under one leading to any, `path()` and `split()` go from a folder and a name to a path and back.

| Route | Path | What |
| --- | --- | --- |
| `genealogy_documents` | `/documents` | the search by a part of the name or of the transcription across all the folders, 60 found at most, then the first folders |
| `genealogy_document_folder` | `/documents/{folder}` | a folder by its path, `/` included, written in any case: its sub-folders, then its documents, 30 a page growing as the member scrolls, under the breadcrumb « Documents › folder › sub-folder », and the search inside it and those under it |
| `genealogy_document` | `/documents/{folder}/{name}` | a document, told from a folder by its extension: a picture read on the page and opening over it (UiBundle's `c975LUi:Image:Zoom`, as GalleryBundle's photos), a PDF its thumbnail opening the file, the breadcrumb « Documents › folder › document » whatever page led to it, the people of the tree it is attached to, its transcription |
| `genealogy_export` | `/sauvegarde/{name}` | a save of the exports folder, downloaded, a PDF report opened in place |

All are `ROLE_USER` and never kept by the browser, the saves privately for an hour. The address of a document still opens it once it is kept in another format (`item-1.pdf` replaced by `item-1.jpg`). The transcription is the one the genealogy software holds (`TranscriptionIndex`): the note written on the media, else the note of a citation carrying it as its scan (each of its scans when it has several, as a record shared by twins), shared by the files of one record (`item-1.jpg` and `item-1.pdf`); otherwise a text file beside the document under the same name, in UTF-8 or as an older Windows editor saves it; a second scan whose name ends with one more part (`item-1-Copy.jpg`) shares the one of the first (`item-1.txt`). Above it, the page names the citation carrying the scan in full, its source, page and addresses linked by their website (`TranscriptionIndex::citationOf()`, `DocumentLibrary::citation()`). A sheet does not write it: a citation carrying a scan reads its act alone, the page cited up to its first comma (`genealogy_citation_short_name`), else « See the record », leading to this page, its note written on the sheet only when its scan has no document page, and the documents of a sheet open on their page too.

`genealogy-exports-folder` (relative to the project, or absolute, `private/medias/genealogy/exports` by default) names the folder the genealogy software's saves and exports are sent to, by FTP like the media, and the bundle offers whatever it finds there: only its files with the extension of a save (`ged`, `gramps`, `gpkg`, `csv`, `pdf`, `vcs`, `ics`, `zip`) are offered, never a database copy left beside them.

Three blocks place them on a page, each drawn for members only and never cached: « Documents » (`genealogy_documents`) the search showing the documents found as the member types, then the first folders each opening its page, « Featured documents » (`genealogy_featured_documents`) documents given by their path with a caption, « Saves and exports » (`genealogy_exports`) the saves as large download buttons with their use, size and day, nothing at all without any.

## Charts and links of the application

An application adds charts of its own to every person by a service implementing `PersonChartProviderInterface` (autoconfigured, tag `c975l.genealogy.person_chart`): `charts()` names each one (`PersonChart`: kind, sub-folder, MCP key, route, label and its domain, listed on the sheet or not), `path()` hands over its PDF, drawing it when asked, and `purge()` removes what a former import left; `PersonChart::$image` names the asset shown on its button. `ChartStore` draws them with the bundle's charts, on demand or ahead by `c975l:genealogy:books`, `ChartArchive` puts them first in the zip, the sheet (each PDF opening in a new tab) and `genealogy_person_documents` list them. A sub-folder the bundle no longer draws in (`DrawingFolders::RETIRED_FOLDERS`, `book`) is kept once a provider claims it. `DocumentName::titled()` names the file handed over after its sub-folder, "SampleJohn-Book-I1.pdf", its A4 sheets "SampleJohn-Book-A4-I1.pdf" for a sub-folder ending in `-a4`, the title read from `chart.file_<folder>` in the `genealogy` domain.

Links of its own go to the sheet, among what is seen on the site, and to « My sheet » by a service implementing `PersonLinkProviderInterface` (tag `c975l.genealogy.person_link`, places `ONLINE` and `ME`), each `PersonLink` read by `genealogy_person_links(place, person)` and over MCP.

An introduction of its own goes to the head of the sheet, after the person's header and out of the sheet's cache, by a service implementing `PersonIntroProviderInterface` (tag `c975l.genealogy.person_intro`): `intro()` returns the HTML the application rendered, sanitized as rich text (`c975l.rich`) when shown, or null, each one read by `genealogy_person_intros(person)` and put in its own section.

### Look and address of the PDFs

The bundle prints its PDFs in one look and leads their QR codes to the page of the person. An application changes them by aliasing three interfaces, none having a service in the bundle:

| Interface | What it gives |
| --- | --- |
| `Chart\PrintStyleInterface` | `color()`: the colour printed for one of the bundle's on the wheel, the trees and the charts of the unions; `name()`: what tells this style from another, the PDFs kept being drawn again when it changes, empty for the colours of the bundle |
| `Link\DocumentUrlProviderInterface` | the absolute address each QR code leads to: `of()` for a document of a person, by its kind (`ChartStore::KINDS`), `union()` for the chart of a union of relatives |
| `Chart\WheelPrintProviderInterface` | `find()`: the print of a person's wheel on A4 sheets the application kept, in a language, or null. The next sheets keep its angles and its grid, so that they fit those already printed, the PDF kept being drawn again when that print changes |

```php
#[AsAlias(PrintStyleInterface::class)]
class PrintStyle implements PrintStyleInterface
```

The print to keep is what `WheelPdf::print($person, $former)` returns (`toArray()`, to store as JSON, read back by `WheelPrint::fromArray()`), null for a wheel holding on one A4 page. Once the tree has changed, `WheelPdf::changes($person, $former)` gives the PDF of the only sheets to print again, shown in red on its plan, null when none has changed.

The cover sheet and the implexes of the ancestors are Twig templates (`book/_cover_sheet.html.twig`, `lineage/ancestor_implexes.html.twig`), restyled by overriding them. `book/cover_sheet.html.twig` and `lineage/ancestor_implexes.html.twig` have the blocks `style` (rules added after theirs) and `decoration` (what is drawn behind the page), `book/_cover_sheet.html.twig` the block `head` and, inside it, `url` (the address written under the dates): extend the original (`{% extends '@!c975LGenealogy/book/cover_sheet.html.twig' %}`) and fill the block.

## Cover sheet

`/personne/{uid}/page-de-garde` (`genealogy_cover_sheet`, `ROLE_USER`) hands over an A4 page to slip in front of someone's papers (`CoverSheet`, `book/_cover_sheet.html.twig`, which an application may slip into its own documents): their name and dates, the address of their page written and as a QR code, their id under it (given by `PersonUrlProviderInterface`, the sheet `genealogy_person` by default, which an application aliases to a service of its own to print another address), their parents, unions, children and trades, then their civil records, ticked when a file proves them and left to tick otherwise, and their other documents, each leading to its page. It opens the book after its cover, is in the zip and kept by `ChartStore` (kind `garde`) until the next import.

`PersonRecords` sorts the files of a person through their names (`RecordName`): a name ending with ids (`SampleJohn-BirthRecord-I1.pdf`) belongs to the people it names alone, whoever else the tree attaches it to, and the record of a couple is kept with the first one named, the other's sheet saying so; the scans page after page and the PDF of one record are one entry. Which civil record a file is comes from its title or name, in English, French or Spanish (`MarriageRecord`, `Acte de naissance`, `PartidaBautismo`…), or from the only event citing it when the name says nothing (`scan-12.jpg`).

`c975l:genealogy:cover-sheets <folder> [xref…]` writes the cover sheets of the people given, of everyone holding a civil record otherwise, in a folder, to print them in one go.

## Translations

The bundle speaks English, French, Spanish, Italian, German, Portuguese, Dutch, Swedish, Norwegian, Finnish, Danish, Polish, Greek, Romanian, Czech, Slovak, Hungarian, Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic in its `genealogy` domain, the narrations of its guided projects in `genealogy_narration` (English, French and Spanish alone), the words of the cover sheet and records in `genealogy_book` (ICU).

## Guided projects

| Project | Steps |
| --- | --- |
| Import the tree | open the screen, pick the file, import, read what it brought |
| Tie an account to its sheet | add a tie, pick the account, pick the person, save |
| Invite a relative | open the invitations, go to the relative's sheet, type their address, send |
| Write a fact | add a fact, name the person, pick their sheet, tell the fact, hide it if not worth telling, save |
| Announce a news | add a news, say what was added, link where it is seen, save |
| Check the tree | open the checks, answer each pair of people, note the dates that cannot be, send the corrected GEDCOM |
| Prepare everything again after an update | open the dashboard, click « Prepare everything again », let the scheduled run draw |

## What this bundle deliberately does not contribute

| Point | Why not |
| --- | --- |
| Editing the tree | the tree is edited in the genealogy software, the database being a copy of its GEDCOM |
| Sitemap, feeds | a family tree is private |
| Content translation | names and places are the tree's own |

---

## AI agent skills

The package ships a skill of its own, `skills/c975l-genealogy/SKILL.md`, written for the coding agent of the site installing this bundle rather than for someone modifying it. Point your agent at it:

```text
vendor/c975l/genealogy-bundle/skills/
```

Nothing is installed, nothing is copied into your project: the file sits in `vendor/` like any other part of the package and follows it at each `composer update`. A user of Claude Code wanting it to load by itself symlinks it into their own skills directory:

```bash
ln -s ../../vendor/c975l/genealogy-bundle/skills/c975l-genealogy .claude/skills/c975l-genealogy
```

`Tests\SkillsTest` keeps the file honest: every path, route, config slug, command and class member it quotes is checked against the sources.
