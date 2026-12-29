<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Konfiguracja

Instrukcja dotyczy dystrybucji polskiberlin 1.0.0.

[Indeks](README.md) | [Instalacja](INSTALLATION.md) | [Struktura witryny](PORTAL_SETUP.md)

## 1. Site Set i witryna

Site Set `rbc/polskiberlin`, zapisany w `Configuration/Sets/SitePackage/config.yaml`, zależy od `bootstrap-package/full`. W Sites > Setup przypisz go do witryny z identyfikatorem **polskiberlin**. Jest to stała `PortalScope::SITE`, a nie konfigurowalna etykieta. Bez niej własne middleware, moduły i źródła indeksu nie obsługują właściwego drzewa. Konfiguracja witryny znajduje się w `typo3conf/sites/polskiberlin/` (Classic) albo `config/sites/polskiberlin/` (Composer).

Wybierz właściwy rootPageId, base URL HTTPS oraz domyślny język 0 (PL), locale polski i strefę czasu aplikacji Europe/Berlin. Nazwy systemowych ustawień językowych bierz z formularza TYPO3. Przykład wybranych ustawień `config.yaml`:

~~~yaml
rootPageId: 100
base: 'https://portal.example/'
dependencies:
  - rbc/polskiberlin
~~~

To fragment, nie kompletny Site config. UID 100 i domena są fikcyjne. Wyszukiwanie i taksonomia bieżącego wydania działają w języku 0, na rekordach Live, a nie jako automatycznie wielojęzyczne moduły.

## 2. Site Settings

Liczbowe wartości domyślne to 0; brak poprawnych ustawień nie stanowi kompletnej instalacji. PID to UID folderu (doktype 254) w drzewie witryny. UID magazynu FAL oznacza rekord storage, nie PID.

| Klucz ustawienia | Znaczenie |
| --- | --- |
| `polskiberlin.catalog.eventPid` | magazyn Event i terminów |
| `polskiberlin.catalog.organizationPid` | magazyn Organization i relacji/kanałów |
| `polskiberlin.catalog.placePid` | magazyn Place i kanałów |
| `polskiberlin.taxonomy.storagePid` | magazyn drzewa sys_category |
| `polskiberlin.catalog.submissionPid` | prywatna kolejka zgłoszeń |
| `polskiberlin.search.storagePid` | osobny magazyn indeksu ke_search |
| `polskiberlin.account.usersPid` | folder kont i grup FE |
| `polskiberlin.account.interactionsPid` | folder prywatnych interakcji |
| `polskiberlin.account.defaultGroupUid` | grupa FE dodana po aktywacji; musi należeć do magazynu kont |
| `polskiberlin.submissions.storage` | prywatny lokalny storage FAL poza WWW |
| `polskiberlin.submissions.approvedStorage` | lokalny publiczny storage zaakceptowanych zdjęć |
| `polskiberlin.submissions.approvedFolder` | katalog zaakceptowanych zdjęć w /polskiberlin-approved/ |
| `polskiberlin.map.style` | styl MapLibre; domyślnie https://tiles.openfreemap.org/styles/liberty |
| `polskiberlin.footer.legal`, `polskiberlin.footer.funding`, `polskiberlin.footer.about`, `polskiberlin.footer.contact`, `polskiberlin.footer.privacy` | UID stron stopki, zapasowo wyszukiwane po slugu |

Przykład fragmentu `settings.yaml` w katalogu witryny. Wszystkie liczby są fikcyjne i wymagają zastąpienia rzeczywistymi UID z nowej instalacji.

~~~yaml
polskiberlin.catalog.eventPid: 201
polskiberlin.catalog.organizationPid: 202
polskiberlin.catalog.placePid: 203
polskiberlin.taxonomy.storagePid: 204
polskiberlin.catalog.submissionPid: 205
polskiberlin.account.usersPid: 206
polskiberlin.account.interactionsPid: 207
polskiberlin.search.storagePid: 208
polskiberlin.account.defaultGroupUid: 301
polskiberlin.submissions.storage: 5
polskiberlin.submissions.approvedStorage: 4
polskiberlin.submissions.approvedFolder: '/polskiberlin-approved/'
polskiberlin.map.style: 'https://tiles.openfreemap.org/styles/liberty'
polskiberlin.footer.legal: 151
polskiberlin.footer.funding: 152
polskiberlin.footer.about: 153
polskiberlin.footer.contact: 154
polskiberlin.footer.privacy: 155
~~~

Ustawienia definiuje `Configuration/Sets/SitePackage/settings.definitions.yaml`. Po zmianie przez pliki użyj mechanizmu odświeżenia Site cache (TYPO3 14.3 cache'uje rozwiązaną konfigurację witryny). Sprawdź drzewo, nie tylko numery UID.

## 3. Routing, TypoScript i strony

`Configuration/Sets/SitePackage/setup.typoscript` ustawia szablon Portal, `PortalPageProcessor`, własny CSS/JS, provider tytułów, sitemap i CASE `lib.polskiberlin.catalog`. Formularze i konto nie używają publicznego cache. Nagłówek i stopka bazują na ustawieniach i stronach witryny.

`route-enhancers.yaml` zawiera trzy enhancery Extbase z `PersistedAliasMapper` (pole `slug`) i `limitToPages: [0]` jako neutralnymi wartościami początkowymi. **Obowiązkowo zastąp te listy nowymi UID stron szczegółów**, np. przez nadpisanie konfiguracji witryny (przykład dla Event). Nie polegaj na samym skopiowaniu pliku Site Set. Ustal faktycznie rozwiązaną konfigurację i sprawdź generowanie URL i wejście bezpośrednio.

~~~yaml
routeEnhancers:
  PolskiberlinEventDetail:
    type: Extbase
    limitToPages: [111]
    extension: Polskiberlin
    plugin: EventDetail
    defaultController: 'Catalog::showEvent'
    routes:
      - routePath: '/{slug}'
        _controller: 'Catalog::showEvent'
        _arguments: { slug: record }
    aspects:
      slug:
        type: PersistedAliasMapper
        tableName: tx_polskiberlin_domain_model_event
        routeFieldName: slug
~~~

Powtórz dla `PolskiberlinOrganizationDetail` (Plugin `OrganizationDetail`, `Catalog::showOrganization`, tabela `tx_polskiberlin_domain_model_organization`) i `PolskiberlinPlaceDetail` (`PlaceDetail`, `Catalog::showPlace`, `tx_polskiberlin_domain_model_place`), z właściwymi UID. Zachowaj również enhancer Sitemap z czterema wariantami `pages`, `event`, `organization`, `place`. Route enhancer nie zastępuje ochrony publiczności rekordów sprawdzanej w repozytorium. [Odtworzenie witryny](PORTAL_SETUP.md).

## 4. Taksonomia, dzielnice i widoki

Użyj modułu administratora `polskiberlin_taxonomy` do podglądu i odtworzenia słownika. Właściwe kategorie muszą pochodzić z ustawionego folderu oraz drzewa o kluczu `polskiberlin`. Kod dzielnicy na stronie dziecku `/dzielnica` ustaw w polu `tx_polskiberlin_district_code`. Inne strony redakcyjne: `tx_polskiberlin_district_assignment` i `tx_polskiberlin_search_topics`. Utrzymuj stabilne klucze; [taksonomia](TAXONOMY.md).

Wyszukiwanie i kalendarz używają wspólnych filtrów, nie oddzielnego pluginu ke_search na każdej stronie. Kalendarz FullCalendar używa Europe/Berlin, jego widoki i granice zakresów ustala aplikacja, nie dodatkowe Site Setting. MapLibre ładuje styl z ustawienia powyżej, a współrzędne pochodzą z zatwierdzonych danych redakcyjnych. [Parametry i API](MAP_AND_SEARCH.md).

## 5. Poczta i formularze

`PortalMail` czyta plik `system/polskiberlin-mail.php` względem katalogu konfiguracji TYPO3 (Classic: typo3conf; Composer: config). Plik pozostaje poza publicznym pakietem i powinien być chroniony przed dostępem WWW. Przykład schematu, z fikcyjnymi wartościami i sekretem przekazanym w środowisku:

~~~php
<?php
return [
    'host' => 'smtp.example.org',
    'port' => 587,
    'username' => getenv('PORTAL_SMTP_USER'),
    'password' => getenv('PORTAL_SMTP_PASSWORD'),
    'fromEmail' => 'portal@example.org',
    'fromName' => 'Portal lokalny',
    'recipientEmail' => 'redakcja@example.org',
];
~~~

Klucze host, username, password, fromEmail, fromName muszą być niepustymi napisami; port jest liczbą z zakresu 1-65535. Opcjonalne `caPath` wskazuje zaufany katalog certyfikatów CA. Nie wyłączaj weryfikacji certyfikatów. Implementacja wymaga TLS (465 dla połączenia implicit TLS, pozostałe porty z negocjacją TLS).

**Odbiorca** kontaktu i powiadomień redakcyjnych jest obowiązkową, poprawną składniowo wartością recipientEmail w pliku SMTP. Brak lub błędna wartość blokuje wysyłkę tych wiadomości; nie ma domyślnego odbiorcy wiadomości redakcyjnych. Wiadomości kont są kierowane do odbiorcy właściwego dla danej operacji konta. Zweryfikuj własną skrzynkę i użyj kontrolowanych adresów testowych.

Moduł zgłoszeń pozwala administratorowi przełączać wymaganie logowania; domyślnie formularz jest publiczny. Kontakt pozostaje publiczny. Uzupełnij strony polityki prywatności i regulaminu, skonfiguruj odnośniki i zweryfikuj treść zgód odpowiednią dla operatora.

## 6. FAL i role

1. Utwórz niepubliczny lokalny storage poza document root, bez publicznego URL, dla załączników kolejki. Nie dodawaj go jako ogólnego File Mount redaktorom.
2. Utwórz osobny katalog publicznych zaakceptowanych zdjęć na publicznym local storage, zapewnij prawa do zapisu i odczytu. Zdjęcia publikowane są po zatwierdzeniu.
3. Grupa FE w folderze kont służy wyłącznie dostępowi FE. Redakcję skonfiguruj jako zwykłą grupę BE: DB Mount na root portalu, Category Mount na korzeń słownika, wybrane publiczne File Mounts, tabele katalogu i treści, uprawnienie `polskiberlin:moderate` do kolejki. Bez magazynów kont, sesji, interakcji i indeksów.
4. Administrator ma moduły indeksu, taksonomii i ustawień kolejki. Komenda `polskiberlin:editors:configure` ma domyślny tryb przeglądu; `--apply` zapisuje konfigurację. Jej predefiniowane nazwy i katalogi są specyficzne dla projektu. Sprawdź wynik i wymagane katalogi, zanim użyjesz trybu zapisu; alternatywnie skonfiguruj grupy ręcznie. [Bezpieczeństwo](SECURITY_AND_PRIVACY.md).

## 7. Indeksowanie i zadania

Przebudowę wykonaj w module Indeks polski.berlin (Sites), następnie zaplanuj regularne odświeżanie, ponawianie zaległości i retencję przez Scheduler/cron. Własne komendy: `polskiberlin:search:refresh`, `polskiberlin:search:refresh --pending`, `--status` i `polskiberlin:submissions:retention`. Szczegóły [utrzymania](MAINTENANCE.md). Nie używaj domyślnego globalnego czyszczenia ke_search na współdzielonej bazie.

## Adaptacja

Dostosowanie innego portalu obejmuje markę, nagłówek, odnośniki stopki, treści prawne, odbiorcę poczty, slugi, dzielnice, geometrię, strefę czasu, kategorie i reguły grup; należy zachować wymaganą informację o dofinansowaniu. Część jest konfigurowalna w ustawieniach, pozostałe stałe i reguły są zaimplementowane w klasach `PortalScope`, `PortalPages`, `PortalPageProcessor`, `EventTime`, `PortalMail` i szablonach. Nie zmieniaj identyfikatora site w samym YAML bez dostosowania tych mechanizmów. Projekt nie jest generatorem dowolnej topologii witryny. Nie używaj znaków i informacji w sposób sugerujący oficjalne powiązanie innego wdrożenia z polski.berlin; zachowaj atrybucję utworów i licencje.

## Informacja licencyjna

Konfiguracja rozszerzenia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
