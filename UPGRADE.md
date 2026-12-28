# Upgrade

## v1.34.0

- `TreeCalendar` takes `PersonUrlProviderInterface` in place of `UrlGeneratorInterface`, autowired: a class extending it, or a definition giving its arguments, passes it instead.

## v1.30.0

- The columns `notes` of `genealogy_event` and `other_names` of `genealogy_person` are added: generate and run the migration.
- `RecordMapper::VERSION` is 13: the next import, even of an unchanged file, reads the notes on the events and the other names of the people; `php bin/console c975l:genealogy:import` reads the file kept from the last import again.
- A site overriding `person/show.html.twig` includes `person/_other_names.html.twig` and, under the line of an event, `person/_event_notes.html.twig` itself; one overriding `person/_history_days.html.twig` adds the kinds `other_name` and `event_note`.

## v1.29.0

- The table `genealogy_duplicate` is added: generate and run the migration.
- `RecordMapper::VERSION` is 12: the next import, even of an unchanged file, looks for the people who may be one.
- `GedcomImporter` takes `Duplicates`, `CoverSheet` takes `PersonUrlProviderInterface` in place of `UrlGeneratorInterface`, all autowired: a class extending them, or a definition giving their arguments, passes them instead.

## v1.26.0

- [BC-Break] `PreviewStore`, the route `genealogy_chart_preview`, `ChartStore::preview()` and `PersonChartProviderInterface::preview()` are gone: a provider drops its `preview()` and may name the picture of its button by `PersonChart`'s last argument `image` (an asset path); a link to `genealogy_chart_preview` points to `bundles/c975lgenealogy/images/charts/{kind}.svg`. The routes `genealogy_tree_preview` and `genealogy_ancestor_map_preview` and `AncestorPlaces::sketch()` are gone too, their pictures being `charts/arbre.svg` and `charts/carte.svg`. The next preparation removes the previews kept in `thumbnails`.
- `c975l:genealogy:books` takes `--locale` (the language of the command by default) and no longer runs in the preparation: a site wanting the PDF drawn ahead runs it by hand. `BooksCommand` no longer takes `PreviewStore`, `PrepareCommand` takes `ThumbnailStore` in its place, autowired.
- A site reading several trees in one process (a command run for each tree, a worker) calls `TreeStateResetter::reset()` when it switches tree; a service of its own keeping tree data implements `TreeStateInterface`.

## v1.25.0

- [BC-Break] The book leaves the bundle: `BookBuilder`, `BookCover`, `BookNarrator`, `BookStore`, `BookController`, the routes `genealogy_book`, `genealogy_book_retry` and `genealogy_person_pdf`, the template `book/book.html.twig`, the guided project « Compose the cover of the books » and the `book.*` sentences of the `genealogy_book` domain are gone. An application keeping a book brings it back as a chart of its own (`PersonChartProviderInterface`, its folder `book` then kept); otherwise the next preparation removes `prints/book/` and `thumbnails/book/`, and the shared block `genealogy-book-cover` may be deleted.
- `c975l:genealogy:books` draws the charts of the bundle and those of the application, no longer a book; `ChartStore` and `PrintMcpProvider` take the providers and `PersonLinks`, `ChartArchive` and `PreviewStore` no longer take `BookStore`, all autowired.
- `GedcomStore` dispatches `TreeImportedEvent` after each import, takes the event dispatcher, autowired.
- `GedcomStore`, `ChartStore`, `PreviewStore`, `ThumbnailStore` and `PrivateFoldersCacheWarmer` take `TreeFoldersInterface`, autowired, in place of their folder paths: a class extending one of them, or a definition giving these paths, passes it instead.
- The columns `uid` and `file_uid` are added to `genealogy_person` and `genealogy_family`, and the unique index on their xref dropped: generate and run the migration.
- The next scheduled `c975l:genealogy:prepare` (or the next import) gives everyone a uid and moves to it the accounts, facts, history, records not found, reports, invitations and drawings kept under an xref (`UidBackfill`), or else the first visit of a former xref address of the tree; then ask the whole preparation (`genealogy_prepare` or the dashboard tile) so that the charts are drawn again under the uids.
- Routes of a person take `{uid}`: a link built with `person.xref` passes `person.uid`; a former xref address answers 302, never cached, to the uid while that xref is in the tree.
- `getXref()` of `Account`, `Fact`, `HistoryEntry` and `UnfoundRecord` becomes `getUid()`, `AccountRepository::findXrefOf()` becomes `findUidOf()`.
- `GedcomImporter` and `PrepareCommand` take `UidBackfill`, `GedcomImporter` takes `RecordMatcher` too, `GedcomController` and `GenealogyMcpProvider` take `ImportChecks`, `UidBackfill` takes `ManagerRegistry` (each table written through the manager mapping it), `ImportChecks` and `LegacyXrefListener` take `UidBackfill`, all autowired.

## v1.24.0

- `c975l/core-bundle` `^1.123` is required, whose own upgrade adds the table `site_invitation`: generate and run the migration.
- A site overriding `person/show.html.twig` adds the link given by `genealogy_invitation_url(person)` itself, null for anyone but an administrator.

## v1.23.0

- The column `type` is added to `genealogy_event`: generate and run the migration, then import the tree again (`RecordMapper::VERSION` is 10: `php bin/console c975l:genealogy:import`, or the next file dropped) so that the custom events are named by their type.
- A custom event (`EVEN`, `FACT`) no longer holds its type in its value (« Prize : Item award 1 » is now the type « Prize » and the value « Item award 1 »): a template writing `event.value` for one names it with `event|genealogy_event_label`.
- The events carry the class of their family (`genealogy-event--birth`, `--union`, `--death`...) beside that of their kind, the colours being set on the family: a site colouring `.genealogy-event--birt` itself moves its rule to `.genealogy-event--birth`.
- `HistoryExtension` takes `EventActs`, autowired; the key `label.genealogy_history_before` is removed, a day of the history being told by its date alone.

## v1.22.0

- The columns `rule` and `hidden` are added to `genealogy_fact`: generate and run the migration, then import the tree again (`RecordMapper::VERSION` is 9, the last file being read once more: `php bin/console c975l:genealogy:import`, or the next file dropped) so that the facts are found.
- An import no longer writes a news: the lines it wrote (« 12 people added to the tree… ») are now told by the history of the tree, to delete from the back office if a page shows both. A page listing the news may show `genealogy.history` instead, the news then among the days of the history.
- `GedcomImporter` takes `FactDetector` instead of the translator, autowired.

## v1.20.0

- The PDF of `private/medias/genealogy/prints` and their previews in `thumbnails` are kept in one sub-folder per kind, named after the id and the language (`prints/wheel/I1-fr-….pdf`, `prints/book/I1-….pdf`). Those already drawn are moved by themselves when the container is built, nothing being drawn again; a script reading these folders must look one level deeper.
- `DocumentName` is a service, its methods no longer static, and names the documents in the reader's language (`SampleJohn-Wheel-I1.pdf`, `SampleJohn-Roue-I1.pdf`); `ChartArchive`, `BookController`, `ChartController`, `CoverSheetsCommand` and `LineageController::implexPdf()` take it, autowired.

## v1.19.0

- The last GEDCOM is read once more at the next import (`RecordMapper::VERSION` is 8): run `php bin/console c975l:genealogy:import`, or drop the next file, so that the civil records are tied to their events. A citation may now have an empty `source`.
- `WheelPdf` and `TreeController` take `EventActs`, autowired. Every chart kept as a PDF is drawn again, with the ticks of the wheel: by itself the first time it is asked for, or ahead with `php bin/console c975l:genealogy:prepare --all`.
- A template overriding `@c975LGenealogy/tree/wheel.html.twig` draws the ticks of each sector from `cell.ticks`, out of the link of the sector.

## v1.18.0

- `ChartStore` and `BookBuilder` take `CoverSheet`, autowired. Every book is drawn again, opening with the cover sheet: ask the whole preparation (`php bin/console c975l:genealogy:prepare --all`, or « Prepare everything again » on the dashboard).
- A template overriding `@c975LGenealogy/book/book.html.twig` includes `@c975LGenealogy/book/_cover_sheet.css.twig` in its style and `@c975LGenealogy/book/_cover_sheet.html.twig` after the cover to have it.

## v1.17.0

- The last GEDCOM is read once more at the next import (`RecordMapper::VERSION` is 7): run `php bin/console c975l:genealogy:import`, or drop the next file, so that the addresses of the residences and the titles of the events show.
- `ChartStore::fileName()` is gone, the PDF and the zip being named by `DocumentName` (`SampleJohn-Roue-I1.pdf`); `LineageController::implexPdf()` takes `FamilyRepository`, autowired.
- `Source::getUrl()` is gone: use `genealogy_citation_urls(citation, source)`.
- A template overriding `@c975LGenealogy/person/show.html.twig` reads the life with `genealogy_life(person, circle.unions)`; `person/_family.html.twig` no longer writes the sources of the unions, `components/Event/Line.html.twig` takes `tie` and `people`, and an override of `calendar/agenda.html.twig` marks the day asked for with `day.chosen` and the id `jour`.

## v1.16.0

- The folders of `private/medias/genealogy` are renamed: `livres` to `prints`, `vignettes` and its `apercus` to `thumbnails`, `sauvegardes` to `exports`. They are moved by themselves when the container is built, with the setting `genealogy-exports-folder` when it still names the former default; a file already there under the same name is left in the former folder, to be deleted by hand.
- Whatever sends the saves of the genealogy software to the server (FTP, script) must now send them to `private/medias/genealogy/exports`.
- A table `genealogy_history` is created: generate and run the migration, then import the tree again so that the history starts (`php bin/console c975l:genealogy:import`, the last file being read once more, or the next file dropped).
- `GedcomImporter` takes `HistoryRecorder` as its last argument, autowired, and `import()` the path of the former file as an optional third one; `RecordMapper::name()`, `eventValue()`, `address()` and `pointed()` are public and static.
- The links of `HourglassLayout::of()` join two people each and name them (`people`), a parent and their children no longer sharing one path: a template overriding `@c975LGenealogy/tree/tree.html.twig` includes `@c975LGenealogy/tree/_cursor.html.twig` and dates what it draws to have the cursor.

## v1.14.0

- The implexes of the ancestors are now a PDF: `genealogy_ancestor_implexes` opens it, `genealogy_ancestor_implexes_preview`, `genealogy_ancestor_implexes()`, `genealogy_implex_curve()` and `lineage/_implex_figures.html.twig` are gone; a template overriding `@c975LGenealogy/lineage/ancestor_implexes.html.twig` now draws the HTML of that PDF (`person`, `implexes`, `curve`).
- `ChartStore` takes `AncestorImplexesPdf` after `ImplexPdf` and a `TagAwareCacheInterface` after the translator, `PrintMcpProvider` takes `ChartStore` after `ChartCatalog`, `LineageExtension` no longer takes `AncestorImplexes`, all autowired.
- The book loses its implexes: run `php bin/console c975l:genealogy:prepare --all` once deployed, so that the books are drawn again and the implexes drawn ahead.

## v1.4.0

- `Person` gains the columns `birth_date` and `death_date`: run the migration, then import the tree again (`php bin/console c975l:genealogy:import`, the last file being read anew as `RecordMapper::VERSION` is 6) so that the dates show in full, and `php bin/console c975l:genealogy:prepare --all` for the books, wheels and trees.
- `EventActs::year()`, `WheelLayout::years()` and `TreeLayout::unionYears()` are gone: use `EventActs::date()`, `EventActs::lifeSpan()` and `EventActs::unionDates()`, each taking the closure `EventActs::translator($translator)` gives.
- `HourglassLayout::of()`, `WheelLayout::of()` and `PersonRepository::choices()` take that closure as their last argument; `ActExtension` and `TreeController` are autowired with the translator, `TreePdf` and `WheelPdf` with the URL generator (last argument).
- A template overriding `@c975LGenealogy/tree/tree.html.twig` calls `genealogy_union_dates(family)` instead of `genealogy_act_year()`.

## v1.3.0

- `WheelStore` is renamed `ChartStore` (same constants `WHEEL` and `WHEEL_SHEETS`, and the trees' kinds): rename it where it is injected.
- `WheelPdf` takes a `SheetPrinter` after its translator, autowired; `WheelPdf::MIN_A4_TEXT` is now `SheetPrinter::MIN_A4_TEXT`.
- The citations now keep the scan of the record they cite (`RecordMapper::VERSION` 5), which the ticks of the trees lead to: import the tree again once deployed (`php bin/console c975l:genealogy:import`, the last file being read anew).
- The books are drawn again (JPEG thumbnails), the wheels and trees are new (ticks, unions, the Sosa numbers explained): run `php bin/console c975l:genealogy:prepare --all` once deployed and imported, so that no member waits on a book's page.
- `TreePdf` takes `EventActs` after `SheetPrinter`, autowired; `TreeLayout::of()` takes an optional closure giving the address of the record attesting a date.
- The sheet printed alone is gone (`BookStore::sheet()`, `BookBuilder::sheet()`, `PreviewStore::SHEET`): its address sends to the book. Its files may be deleted: `rm private/medias/genealogy/livres/fiche-*.pdf private/medias/genealogy/vignettes/apercus/fiche-*.webp`.
- A template overriding `@c975LGenealogy/person/_documents.html.twig` can call `genealogy_chart_needs_sheets(person, kind)`; `genealogy_wheel_needs_sheets(person)` still works.
