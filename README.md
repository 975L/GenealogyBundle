# GenealogyBundle

[![GitHub](https://img.shields.io/github/license/975L/GenealogyBundle)](https://github.com/975L/GenealogyBundle/blob/main/LICENSE)
[![Packagist Version](https://img.shields.io/packagist/v/c975l/genealogy-bundle)](https://packagist.org/packages/c975l/genealogy-bundle)
[![PHP Version](https://img.shields.io/packagist/php-v/c975l/genealogy-bundle)](https://packagist.org/packages/c975l/genealogy-bundle)

<p align="center"><img src=".github/images/GenealogyBundle.svg" alt="GenealogyBundle"></p>

**Your family tree on your site, read from the GEDCOM your genealogy software exports: no static export to upload, no copy to keep in step by hand.**

> **BUNDLE UNDER DEVELOPMENT — USE AT YOUR OWN RISK**

> **TL;DR** — GenealogyBundle imports the GEDCOM exported by Gramps (or any genealogy software writing GEDCOM 5.5.1) as people, families, events, places and media, kept under the ids of the software so that whatever points to a person survives the next import. The tree itself stays in the software. It rests on CoreBundle; install it with Composer, then follow the installation steps.

## What you get

- The GEDCOM sent from the back office or the console becomes the tree of the site, an identical file changing nothing
- People, families, events, places with their coordinates, media and their transcriptions
- Records kept under the ids of the genealogy software (`I0001`), a person the file no longer holds being removed
- The header of the file (the submitter's address, phone, email) never read; the address of an event read for the members only, its city becoming its place when no `PLAC` names one
- Person sheets, « My family », an ancestor wheel and a printable book per person, its photos and documents with their thumbnails
- A search of the people, the tree in the Topola viewer, and a yearly calendar of the births, marriages and deaths for an agenda application
- Facts and stories about the people, written on the site, shown on their sheet and in their descendants' « My family »
- News of what was added to the genealogy, one written by each import that brings new people or documents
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

> **For developers** — `GedcomStore::replace()` keeps a new GEDCOM and imports it, `GedcomImporter::import()` brings a file into the database, `GedcomParser` reads it into `GedcomNode` records, `GedcomDate::parse()` reads a GEDCOM date. A person is named by `Person::getXref()`, never by its database id.

### Contents

- **Setup** — [requirements](#requirements) · [installation](#installation)
- **Using it** — [importing the tree](#importing-the-tree) · [what is read](#what-is-read) · [members' pages](#members-pages) · [ancestor wheel](#ancestor-wheel) · [facts](#facts) · [news](#news) · [home page blocks](#home-page-blocks) · [calendar](#calendar) · [MCP tools](#mcp-tools) · [media and thumbnails](#media-and-thumbnails) · [book](#book) · [translations](#translations) · [guided projects](#guided-projects) · [what it does not contribute](#what-this-bundle-deliberately-does-not-contribute) · [AI agent skills](#ai-agent-skills)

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
- People (`Person`): given names and surname, sex, life span, the family they are a child of, their notes and media
- Families (`Family`): the couple, the children and the events of the union (marriage, divorce...)
- Events (`Event`): their kind (the GEDCOM tag), their date as written and read by `GedcomDate` into a sortable key and a qualifier (about, before, between...), their place and value (the occupation of an `OCCU`), in the order the software wrote them
- Places (`Place`): once whatever the number of events held there or the case and accents they are written with, with the coordinates of the file, a place nobody uses any more removed
- Media (`Media`): a path kept from the media folder on, a title, and the note of the media, which is the transcription of a scanned record
- Ids kept as the software writes them, case included (`I1` and `i1` are two people, the xref columns in `utf8mb4_bin`), any but a slash or an at sign accepted by the routes (`Person::XREF_REQUIREMENT`)
- An import that updates each record under its id rather than emptying the tables, and removes what the file no longer holds (`GedcomImporter`), recorded with the file's sha256 (`ImportLog`)
- A person's sheet (`/personne/{xref}`): life span, occupations, events with their dates in the reader's language, notes, close family and records, cached until the next import
- « My family » (`/ma-famille`): the member's coming birthdays and close family, once an administrator has tied their approved account to who they are in the tree (`Account`), the tie erased with the account (`UserAnonymizedEvent`)
- An ancestor wheel as a printable vector PDF, as one poster or as overlapping A4 sheets with an assembly plan (`WheelPdf`), see [ancestor wheel](#ancestor-wheel)
- A printable book per person (`/livre/{xref}`): full sheet with photos, descendants and ancestors told over seven generations, every ancestor listed, drawn once then kept until the tree changes what it shows, see [book](#book)
- An index of the surnames (`/noms`) and the places on a map (`/lieux`, UiBundle's map), each place with who was born, married or died there
- A search of the people by their names or id, every word found whatever its accents (`/recherche`, `PersonSearch`)
- The tree opened in the [Topola](https://github.com/PeWu/topola-viewer) viewer, which reads, through a signed address valid one hour (`/topola`), a copy of the GEDCOM kept without the submitter nor any address, phone, e-mail or website (`GedcomRedactor`)
- A calendar of the births, marriages and deaths of a known day, every year, for an agenda application to subscribe to (`/agenda/{token}.ics`, `TreeCalendar`)
- Facts (`Fact`): notable facts and stories written on the back office about a person, kept by their id in the genealogy software, shown on their sheet and in their descendants' « My family », offered to UiBundle's « collection » block whole (`genealogy.facts`) or as the date of the latest (`genealogy.facts_latest`)
- News (`NewsItem`): dated lines of what was added to the genealogy, written on the back office or by an import bringing new people or documents, offered to UiBundle's « collection » block (`genealogy.news`)
- Block « Search in the tree » (`genealogy_search`) and the members' pages (My family, surnames, places, search) offered as targets of menus and cards (`LinkableRouteProviderInterface`)
- MCP tools (ConfigBundle's `McpToolProviderInterface`): the people searched and read, the media listed with their transcriptions and people, the last import, the ties between accounts and sheets read and written, the facts and the news listed, read, added and written
- The media files served to members from a folder outside the public one, their thumbnails drawn once by Imagick and kept under the fingerprint of their file, see [media and thumbnails](#media-and-thumbnails)
- A demo dataset (UiBundle's `DemoFixtureProviderInterface`): a fictional family over four generations, read from `config/demo/tree.ged` the way a real GEDCOM is imported
- Four back-office screens contributed to the EasyAdmin dashboard (`MenuProviderInterface`): the GEDCOM sent with the last imports beside it, the facts, the news, and the accounts tied to their sheets
- Guided projects (`GuidedProjectProviderInterface`): importing the tree, tying an account to its sheet, writing a fact, announcing a news
- Its own `genealogy` translation catalogue, in English, French and Spanish
- **A skill for coding agents**, shipped in the package and read straight from `vendor/` — see [AI agent skills](#ai-agent-skills)

---

## Requirements

- PHP >= 8.4, Symfony 8
- [c975L/CoreBundle](https://github.com/975L/CoreBundle) — ConfigBundle and UiBundle in one package: the dashboard, the configuration, the user accounts, the PDF engine of the book
- The `imagick` extension for the thumbnails (with Ghostscript for those of PDF files): without it, the pages and the book show the titles alone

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

Export the tree as GEDCOM from the genealogy software, then send it from the back office (Genealogy › Tree (GEDCOM)) or the console:

```bash
php bin/console c975l:genealogy:import path/to/tree.ged
```

The file is imported from a copy of its own, then kept in `var/genealogy/tree.ged`, with beside it the copy Topola reads (`tree-public.ged`, in UTF-8, without submitter nor contact details): a file that is no GEDCOM or holds nobody is refused, and an import that fails leaves both the database and the file as they were. One import runs at a time (`symfony/lock`). Run without a file, the command imports again the one kept; `--force` imports even a file identical to the last one; a new `genealogy-media-root` counts as a change.

A person is updated under its id in the software at each import: whatever points to `I0001` keeps pointing to them. A person the file no longer holds is removed.

## What is read

| GEDCOM | Kept |
| --- | --- |
| `INDI` | `NAME` (`GIVN`/`SURN`, or `Given /Surname/`), `SEX`, the events of a life, `NOTE`, `OBJE`, the first `FAMC` |
| `FAM` | `HUSB`, `WIFE`, `CHIL`, the events of a union, `OBJE` |
| Events | `DATE`, `PLAC` and its `MAP`, `ADDR` (`ADR1` to `ADR3` and `POST` as the address, `CITY` and `CTRY` as the place when no `PLAC` names one, its lines otherwise), their value, the `TYPE` of a custom `EVEN` or `FACT`; a residence (`RESI`) no value, its `TYPE` holding the address in some software |
| `OBJE` | `FILE` from the media folder on, `TITL`, `NOTE` |
| `NOTE` | read where a record points to it |
| `HEAD`, `SUBM`, `SUBN`, `TRLR` | never |

The media folder is named by `genealogy-media-root` (`Medias` by default): `/home/me/tree/Medias/Photos/a.jpg` is kept as `Photos/a.jpg`.

---

## Members' pages

| Route | Path | What |
| --- | --- | --- |
| `genealogy_person` | `/personne/{xref}` | a person's sheet: life span and occupations, events, notes, parents, grandparents, brothers and sisters, unions and their children, grandchildren, records, the wheel's links |
| `genealogy_my_family` | `/ma-famille` | the member's own page: their coming birthdays and those of their living close family, their close family, their photos and documents, and the stories of their ancestors; « Who are you? » while their account is not tied |
| `genealogy_surnames`, `genealogy_surname` | `/noms`, `/noms/{surname}` | every surname by its first letter, then the people bearing one |
| `genealogy_places`, `genealogy_place` | `/lieux`, `/lieu/{id}` | the located places on UiBundle's map then their list, and what happened in one place, linked from the sheets |
| `genealogy_search` | `/recherche?q=` | the people whose names or id hold every word given, 100 at most |
| `genealogy_topola` | `/topola` | the tree opened in the Topola viewer, through `genealogy_topola_gedcom` (`/gedcom/tree.ged`), a signed address valid one hour that the viewer fetches without a session |

They need `ROLE_USER`, except the GEDCOM handed to Topola, guarded by its signature alone: keep `/gedcom` out of the site's members-only `access_control` paths. A sheet depends on the tree alone and is cached per person and language under the `genealogy_tree` tag, dropped by the next import (`TreeCacheInvalidator`); « My family » depends on the member and on today, and is never cached.

A member's page opens on their own family once their account is tied to who they are in the tree. A member not tied yet is asked « Who are you? » on `/ma-famille`: they search their name and pick their sheet (`genealogy_claim`, a POST with its CSRF token). Every sheet also carries « Tie my account to this sheet », out of its cached fragment, so that a member who picked the wrong one moves to the right one while browsing; an administrator can still set or change the tie on the back office (Genealogy › Accounts and sheets). On a private site, check CoreBundle's `site-registration-approval` so that every account is approved first. The tie is kept by the account's id and the person's id in the genealogy software, so a new import keeps it; it is erased when the account is anonymized or deleted.

---

## Ancestor wheel

A vector PDF drawn by the bundle from any person, with no dependency (`WheelPdf`): each ancestor gets an angle proportional to the branches known above them, weighted by 0.85 per generation; each grandparent has its own colour and lines separate the branches. The text never goes below about 6 pt once printed.

| Route | Path | What |
| --- | --- | --- |
| `genealogy_chart_wheel` | `/roue/{xref}` | one poster page at actual size, cropped to the drawing |
| `genealogy_chart_wheel_sheets` | `/roue/{xref}/a4` | overlapping A4 sheets with an assembly plan, portrait or landscape whichever needs fewer sheets, trimmed top and left, grey glue strips |

Both need `ROLE_USER`. The texts are written in WinAnsi (standard Helvetica): French and Spanish accents, quotes, dashes, « × » and « · » pass, nothing outside Latin-1.

---

## Facts

A fact (`Fact`, back office › Genealogy › Notable facts, `site-role-editor`) tells something about a person: the name as it is to show, the person's id in the genealogy software, the fact itself, and how they relate to the root of the tree. Written on the site rather than in the genealogy software, it is kept from one import to the next by that id.

It shows on the person's sheet (« Stories ») and, through `FactFinder::ofAncestors()`, in the « My family » of each of their descendants, with the generation that separates them. A page composed in the back office shows them with UiBundle's « collection » block: `genealogy.facts` for a members' page, `genealogy.facts_latest` (the date alone) for a public one. `FactCacheListener` drops the `genealogy_facts` cache tag at each change.

## News

A news (`NewsItem`, back office › Genealogy › News, `site-role-editor`) is one dated line of what was added to the genealogy, with an optional link to where it is seen. An import that brings new people or documents writes its own, dated of the day (« 12 people added to the tree ; 3 photos and documents added »); one bringing nothing new writes none. A page shows them with UiBundle's « collection » block, source `genealogy.news`, the latest first; `NewsCacheListener` drops the `genealogy_news` cache tag at each change.

## Home page blocks

The members' home page is composed in the back office from what the bundle offers:

- the block « Search in the tree » (`genealogy_search`), a field sent to `/recherche`, drawn for members only and never cached;
- the members' pages as targets of a card, a button or a menu link: My family, surnames, places, search (`LinkableRouteProvider`);
- the collection sources `genealogy.news` and `genealogy.facts`.

## Calendar

`/agenda/{token}.ics` (`genealogy_calendar`) answers the token set in `genealogy-calendar-token`, compared in constant time; empty, it publishes nothing. An agenda application such as Google Calendar subscribes to that address: every birth, marriage and death of a known day comes back each year, « Birth MARTIN Louis (1950) », with its place and the addresses of the sheets it concerns.

## MCP tools

| Tool | What | Role |
| --- | --- | --- |
| `genealogy_person_search` | the people whose names or id hold every word | `site-role-editor` |
| `genealogy_person_get` | a person: events, parents, unions and children, notes, media and transcriptions | `site-role-editor` |
| `genealogy_surname_list`, `genealogy_place_list` | the surnames with their counts, the places with their coordinates and events | `site-role-editor` |
| `genealogy_media_list` | the media, 50 a page, with their transcription and the people they are attached to, or only those not transcribed yet | `site-role-editor` |
| `genealogy_import_status` | when the tree was last imported and what it holds | `site-role-editor` |
| `genealogy_account_list`, `genealogy_account_set` | the accounts tied to their sheets, and a tie set | `site-role-admin` |
| `fact_list`, `fact_get`, `fact_create`, `fact_edit` | the facts, listed, read, added, written; deleting stays a human's | `site-role-editor` |
| `news_list`, `news_get`, `news_create`, `news_edit` | the news, listed, read, added, written; deleting stays a human's | `site-role-editor` |

The tree itself is never written by a tool: a correction goes into the genealogy software, then a new import.

## Media and thumbnails

The media files stay where the server keeps them, outside the public folder: `genealogy-media-folder` (relative to the project, or absolute, `var/genealogy/media` by default) holds what the GEDCOM paths point to (`Photos/a.jpg`), and `MediaFiles` resolves a path under it and nowhere else.

| Route | Path | What |
| --- | --- | --- |
| `genealogy_media_file` | `/document/{path}` | a media file opened by a member (`ROLE_USER`), kept privately by their browser for an hour |
| `genealogy_media_thumbnail` | `/vignette/{path}` | its thumbnail, behind the signature `genealogy_thumbnail_url()` puts on the page rather than the session, so that a page of many thumbnails does not load the member once for each |

A thumbnail (`ThumbnailStore`) is a JPEG 400 pixels wide, the first page of a PDF or the picture turned upright, named after the fingerprint of its file (path, size, date): drawn the first time it is asked for, served as it is afterwards, drawn again under another name once the file changes. `bin/console c975l:genealogy:thumbnails` draws ahead the missing ones and removes those no media leads to any more: run it after an import.

## Book

`/livre/{xref}` (`genealogy_book`, `ROLE_USER`) hands over a person's book as a PDF: a cover dated by the last import, their full sheet with their photos and documents, their descendants then their ancestors told generation after generation over seven generations, and every known ancestor listed by Sosa number.

`BookBuilder` renders it as HTML (`@c975LGenealogy/book/book.html.twig`), its sentences written by `BookNarrator` in the `genealogy_book` catalogue (ICU, in the person's grammatical gender); UiBundle's `PdfGeneratorInterface` turns it into a PDF, WeasyPrint where the server has it, Dompdf otherwise (`ui-pdf-engine`). `BookStore` names the file after the fingerprint of its HTML: a book is drawn once, served as it is until the tree or the layout changes what it shows, the earlier one of the person removed. One drawing per person at a time (`symfony/lock`); a book of several hundred ancestors takes about ten seconds with WeasyPrint, seven with Dompdf, its thumbnails drawn beforehand (`c975l:genealogy:thumbnails`), the first visit drawing those still missing.

## Translations

The bundle speaks English, French and Spanish in its `genealogy` domain, the narrations of its guided project in `genealogy_narration`, the sentences of the book in `genealogy_book` (ICU).

## Guided projects

| Project | Steps |
| --- | --- |
| Import the tree | open the screen, pick the file, import, read what it brought |
| Tie an account to its sheet | add a tie, pick the account, pick the person, save |
| Write a fact | add a fact, name the person, pick their sheet, tell the fact, save |
| Announce a news | add a news, say what was added, link where it is seen, save |

## What this bundle deliberately does not contribute

| Point | Why not |
| --- | --- |
| Editing the tree | the tree is edited in the genealogy software, the database being a copy of its GEDCOM |
| Maintenance task | an import is the user's, after an export |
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
