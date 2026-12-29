<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Architektura

[Indeks](README.md) | [Model danych](DATA_MODEL.md) | [Rozwój](DEVELOPMENT.md)

Rozszerzenie jest zintegrowanym Site Package i modułem aplikacyjnym w przestrzeni nazw `Rbc\Polskiberlin` (PSR-4). Nie zastępuje systemu stron TYPO3. Wykorzystuje Extbase, Fluid, TCA, DataHandler, DBAL, Dependency Injection, FAL oraz middleware PSR-15. Rejestracje znajdują się w `ext_localconf.php` i `Configuration/Services.yaml` (autowire, autoconfigure). Część wyszukiwania i kont korzysta z precyzyjnie ograniczonych zapytań DBAL zamiast standardowego Extbase persistence.

~~~mermaid
flowchart TD
    FE["Przegladarka FE"] --> MW["Middleware TYPO3 + polskiberlin"]
    MW --> PAGE["PortalPageProcessor / Fluid"]
    MW --> SEARCH["SearchResults / PortalSearch"]
    PAGE --> CAT["CatalogController / repozytoria"]
    PAGE --> FORMS["SubmissionForms / AccountForms"]
    SEARCH --> CAND["SearchCandidates / ke_search"]
    CAT --> DB["MySQL i TCA"]
    CAND --> DB
    SEARCH --> DB
    FORMS --> DB
    FORMS --> MAIL["PortalMail / SMTP"]
    FORMS --> FAL["FAL prywatny"]
    BE["TYPO3 Backend / DataHandler"] --> GUARD["CatalogGuard / RecordGuard"]
    BE --> MOD["Moduly taksonomii, indeksu, moderacji"]
    GUARD --> DB
    MOD --> DB
    MOD --> FAL
    DB --> IDX["PortalIndexer / IndexStorage"]
    IDX --> CAND
    PAGE --> JS["CSS + JS"]
    JS --> MAP["MapLibre / OpenFreeMap"]
    JS --> CAL["FullCalendar"]
~~~

## Warstwy kodu

| Katalog | Odpowiedzialność |
| --- | --- |
| Classes/Domain/Model | Encje Extbase: Event, EventOccurrence, Organization, Place, relacje i kanały; ContentSubmission jako definicja domeny kolejki |
| Classes/Domain/Repository | CatalogRepository i repozytoria typów; CatalogSelection - seryjny dobór publicznych rekordów i terminów |
| Classes/Domain/Event, Location | EventTime, PlaceLocation, EventLocation; reguły czasu i projekcje bezpiecznych danych lokalizacji |
| Classes/Backend | PortalScope, CatalogGuard, RecordGuard, CatalogValidation, EventValidation, TaxonomySynchronizer, IndexDependencies i hooki DataHandler |
| Classes/Controller | CatalogController (FE); TaxonomyController, SearchIndexController, SubmissionController (BE) |
| Classes/Frontend | PortalPages, PortalPageProcessor, SearchView, CatalogQueryMiddleware, SubmissionForms, AccountFragments, PublicImages i PublicPageCache |
| Classes/Search | CatalogSearchSource, EditorialSearchSource, PortalIndexer, IndexStorage, IndexJournal; SearchQuery, PortalSearch, SearchCandidates, SearchResults, SearchTaxonomy, SearchDocument |
| Classes/Submission | SubmissionInput, FormGuard, SubmissionQueue, Moderation, SubmissionPhotos, ApprovedPhotoPublication, Retention, PortalMail, SubmissionSettings |
| Classes/Account | AccountForms, AccountLifecycle, AccountScope, LoginScope, SessionMiddleware, DefaultFrontendGroup, PrivateInteractions, InteractionCounts, DashboardQuery, AccountPassword |
| Classes/Seo | SeoPolicy, SeoMarkup, SeoCanonical, RobotsMiddleware, SeoMiddleware i providery map XML |
| Classes/Command | RefreshSearchCommand, RetentionCommand, ConfigureEditorsCommand |
| Resources/Private | Fluid templates, layouts i partials; słownik, dane geograficzne, XLIFF; pliki niepubliczne |
| Resources/Public | CSS, JS, grafiki i licencjonowane dystrybucje vendor |
| Configuration | Site Set, routing, TCA/Overrides, FlexForms, moduły BE, rejestracja usług i JS |
| ext_tables.sql | Jawne uzupełnienia typu kolumn, indeksów i schematu tabel niepochodzących w całości z TCA |

## Przepływy

**Renderowanie publiczne.** Middleware identyfikuje site i routing, przetwarza dozwolone parametry filtrów. `PortalPageProcessor` rozpoznaje slug i dostarcza kontekst widoku. Dla katalogów `lib.polskiberlin.catalog` wywołuje akcję kontrolera. Repozytorium ogranicza rekordy do magazynu, widoczności i właściwych relacji; szablony Fluid nie powinny pobierać nieprzefiltrowanych adresów. `PortalPages` buduje odnośniki na podstawie aktualnych UID i routera TYPO3.

**Zmiany redakcyjne.** TCA definiuje formularze, rodziców i dzieci IRRE, kategorie oraz FAL. DataHandler podlega regułom `CatalogGuard` i `RecordGuard`; walidacja modelu poprzedza publikację. `SearchIndexUpdates` i `InvalidatePublicPages` aktualizują zależne projekcje. Zmiany slugów współdziałają z Redirects.

**Wyszukiwanie.** Z indeksu tekstowego ke_search wybierane są kandydatury, następnie własna logika filtruje je według publicznej widoczności, czasu, taksonomii i bezpiecznej lokalizacji. Listy, kalendarz i mapa są odmiennymi projekcjami tej samej logiki. Klient nie jest źródłem prawdy o widoczności. Zobacz [API](MAP_AND_SEARCH.md).

**Zgłoszenia i konta.** Indywidualne formularze korzystają z kontrolowanej sesji FE, tokenów i walidacji. Konta używają `fe_users`, modelu sf_register i typowego uwierzytelniania TYPO3, nie drugiego niezależnego systemu haseł. `AccountLifecycle` obsługuje cykl konta, a `PrivateInteractions` zapisuje relacje właściciel-rekord. `SubmissionQueue` i `Moderation` przechowują niepubliczną propozycję oddzielnie od katalogu.

## Frontend, zasoby i cache

Na stronie działa standardowa warstwa TYPO3/Bootstrap Package z wymuszonym własnym szablonem Portal. `portal.js` obsługuje nawigację, `explore.js` koordynuje stan filtrów, `explore-map.js` i `calendar.js` odpowiadają za widoki, `detail-map.js` za lokalizacje szczegółów, `account-ui.js` i `submission.js` za formularze i interakcje. `view-assets.js` ładuje cięższe biblioteki przy potrzebie. CSS jest gotowy do użycia, bez kompilacji. Lokalne biblioteki FullCalendar i MapLibre znajdują się w Resources/Public/Vendor; podkład jest usługą zewnętrzną.

Nie traktuj cache jako uprawnienia. Widoki kont i formularzy mają cache wyłączony, prywatne fragmenty są dynamiczne, szczegóły rekordów i filtry uwzględniają aktualne dane. `PublicPageCache` przechowuje wybrane anonimowe domyślne projekcje wyników i korzysta z cache TYPO3; invalidacja i indeks reagują na zmiany danych. Zewnętrzny HTTP cache nie może utrwalać prywatnych odpowiedzi. Indeks i kolejka opóźnionych aktualizacji są odtwarzalne, ale nie zastępują danych katalogu.

## Granice systemu

Core zapewnia drzewo stron, mechanizmy FE/BE, DBAL, FAL, ścieżki, auth, cache i TCA. Bootstrap Package udostępnia Site Set pełny i standardowe Content Elements, ke_search silnik indeksu tekstowego, sf_register model konta, Redirects obsługę przekierowań, SEO mapy XML i mechanizmy metadanych. Własny kod integruje te narzędzia; publiczny pakiet nie zawiera całych rozszerzeń zewnętrznych. Bezpośrednie zmiany w Core nie są wymagane. [Licencje zewnętrzne](../THIRD_PARTY_NOTICES.md).

## Informacja licencyjna

Architektura rozszerzenia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
