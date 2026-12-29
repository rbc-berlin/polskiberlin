<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Instalacja

Instrukcja dotyczy dystrybucji polskiberlin 1.0.0.

[Indeks](README.md) | Następnie: [odtworzenie witryny](PORTAL_SETUP.md)

## 1. Wymagania techniczne

Instalacja zakłada gotowe, działające TYPO3. Pakiet nie jest dystrybucją Core.

| Komponent | Wymaganie |
| --- | --- |
| TYPO3 CMS | ^14.3 (Core, Redirects) |
| PHP | ^8.2 oraz wymagania Core i zależności |
| Baza danych | MySQL/InnoDB w wersji obsługiwanej przez TYPO3, kodowanie utf8mb4 |
| Bootstrap Package | bk2k/bootstrap-package:^16.0 |
| ke_search | tpwd/ke_search:^7.5 |
| Frontend User Registration | evoweb/sf-register:^14.0.4 |
| Rozszerzenia systemowe TYPO3 | frontend, extbase, fluid, rte_ckeditor, seo, redirects; backend, filelist i zarządzanie instalacją do obsługi redakcji |
| Scheduler | Opcjonalny; zalecany do automatyzacji zadań, alternatywnie cron i CLI TYPO3 |

sf_register dostarcza model i repozytorium wykorzystywane przez moduł kont. W Classic aktywuj wszystkie wymagane rozszerzenia oddzielnie. W TYPO3 14.3 metadane Classic znajdują się w composer.json (wersja i providesPackages).

Rozszerzenie obsługuje tryb Classic oraz Composer. Kod bazy wykorzystuje mechanizmy MySQL/InnoDB i ke_search; nie zakłada zgodności z PostgreSQL ani innymi silnikami. SQLite służy wyłącznie do izolowanych testów. Zakres testów i scenariusze uruchomienia opisano w [Testowanie](TESTING.md).

### PHP i WWW

Zapewnij rozszerzenia wymagane przez TYPO3: PDO i sterownik bazy (pdo_mysql), dom, intl, json, libxml, mbstring, pcre, session, sodium, tokenizer, xml; dodatkowo obsługę plików, OpenSSL/TLS oraz GD z JPEG, PNG i WebP do weryfikacji i ponownego kodowania zdjęć. Dla całego TYPO3 sprawdź pozostałe wymagania pakietów, konfigurację Image Processing i opcjonalne rozszerzenia. Ustaw limity wysyłki ponad 5 MB z zapasem na formularz multipart (np. 10 MB), odpowiednią pamięć i czas pracy; zweryfikuj konto SMTP i zaufane CA. Włącz HTTPS, poprawną konfigurację hostów, rewrite dla czytelnych URL i osobny chroniony katalog zmiennych.

- [Wymagania TYPO3 14.3](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Installation/SystemRequirements/Index.html)
- [Wersje i wymagania systemowe TYPO3](https://get.typo3.org/version/14)

## 2. Classic, bez Composer

1. Przygotuj odrębną testową witrynę lub instalację. Sprawdź kompatybilne wersje wszystkich zależności i aktywuj je w Backend. Można je pozyskać z oficjalnych źródeł poszczególnych rozszerzeń.
2. Umieść katalog otrzymanego kodu rozszerzenia w `typo3conf/ext/polskiberlin/`; w tym katalogu ma znajdować się `composer.json`, `Classes/`, `Configuration/` i `Resources/`, nie dodatkowy zagnieżdżony katalog.
3. W module System > Extensions odszukaj `polskiberlin` i aktywuj zgodnie z mechanizmami Classic. Sprawdź rejestrację PSR-4 i aktywne zależności. Nie edytuj plików Core.
4. W Maintenance / Analyze Database Structure przeanalizuj proponowane zmiany. Zastosuj wymagane dodania tabel, pól i indeksów rozszerzenia. Nie akceptuj niezwiązanych usunięć ani przebudowy tabel innych witryn. Przy aktualizacji istniejących danych zobacz [utrzymanie](MAINTENANCE.md).
5. Wyczyść cache TYPO3 i PHP poprzez właściwy moduł Maintenance. Site Setup: dodaj Site Set `rbc/polskiberlin` i skonfiguruj witrynę według [instrukcji](PORTAL_SETUP.md).

CLI Classic, z katalogu głównego instalacji:

~~~sh
php typo3/sysext/core/bin/typo3 list
php typo3/sysext/core/bin/typo3 cache:flush
~~~

Pierwsze polecenie sprawdza dostępność CLI. Drugie może obejmować wszystkie cache współdzielonej instalacji, wykonuj je w uzgodnionym oknie.

## 3. Composer (lokalny pakiet path)

Przykład dotyczy katalogu głównego istniejącego projektu Composer, w którym publiczny document root jest wydzielony (standardowo `public/`). Pobierz kod ze strony [wydania 1.0.0](https://github.com/rbc-berlin/polskiberlin/releases/tag/v1.0.0), rozpakuj i umieść go w `packages/polskiberlin/`. Nie kopiuj prywatnej konfiguracji z innej instalacji.

Dodaj lub uzupełnij repozytorium w głównym `composer.json` projektu, nie w metadanych rozszerzenia:

~~~json
{
  "repositories": [
    {
      "type": "path",
      "url": "./packages/polskiberlin",
      "options": {
        "symlink": false
      }
    }
  ]
}
~~~

To fragment konfiguracji, nie kompletny plik. Zachowaj istniejące repozytoria projektu. W instalacji developerskiej można zamiast kopii wybrać symlink, jeżeli środowisko go obsługuje.

~~~sh
composer require rbc/polskiberlin:1.0.0
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
~~~

Przed uruchomieniem upewnij się, że lokalne metadane rzeczywiście mają wersję 1.0.0, a solver Composer nie aktualizuje niezamierzonych pakietów. Jeżeli nie są już obecne, doinstaluj potrzebne systemowe pakiety TYPO3 odpowiednie dla ^14.3 (m.in. SEO i RTE CKEditor). Zweryfikuj rozwiązywanie zależności, zawartość lockfile, status pakietów i schemat DB, zanim udostępnisz serwis. Ta metoda korzysta z repozytorium typu path i nie wymaga pakietu w Packagist. Oficjalna instrukcja: [instalacja lokalnych rozszerzeń](https://docs.typo3.org/m/typo3/tutorial-getting-started/14.3/en-us/Extensions/InstallingExtensions.html).

Nie uruchamiaj setup/cache:flush bez kontroli w instalacji obsługującej inne serwisy. Po instalacji wybierz Site Set w Sites > Setup, dostosuj routing i ustawienia oraz przejdź przez [konfigurację](CONFIGURATION.md).

## 4. Kontrola uruchomienia

- Backend bez błędów DI; widoczne moduły taksonomii, indeksu i zgłoszeń.
- Witryna główna, strony list/szczegółów i trzy widoki wyszukiwania działają. Przy pustych magazynach lista jest pusta, a nie błędem.
- Własne tabele i kolumny obecne, taksonomia odtworzona, indeks odbudowany wyłącznie dla tej witryny.
- Uprawnienia i prywatny FAL sprawdzone przed przyjęciem zgłoszeń. Test SMTP wykonaj na kontrolowanych adresach, a nie z przypadkowymi odbiorcami.
- Stopka wyświetla informację o dofinansowaniu i odnośniki; mapy mają widoczną atrybucję.
- Wykonaj [scenariusze testowe](TESTING.md) w izolowanej instalacji. Instalacja samych plików nie tworzy drzewa stron, rekordów ani użytkowników.

## Informacja licencyjna

Instalacja rozszerzenia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
