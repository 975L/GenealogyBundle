# Changelog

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
