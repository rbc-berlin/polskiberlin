<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Testowanie

Instrukcja dotyczy dystrybucji polskiberlin 1.0.0.

[Dokumentacja](README.md) | [Rozwój](DEVELOPMENT.md) | [Diagnostyka](TROUBLESHOOTING.md)

## 1. Założenia

Testy wykonuj w odizolowanej instalacji z fikcyjnymi rekordami, osobnymi kontami FE i BE, kontrolowaną pocztą i niezależnym storage. Dobierz scenariusze do używanego trybu Classic lub Composer i konfiguracji wdrożenia.

Przygotuj dwie dzielnice, organizację, miejsce z publiczną i przybliżoną lokalizacją, wpis z ukrytą lokalizacją, kilka wydarzeń (wiele terminów, całodniowy, bez końca, online, odwołany, archiwalny), stronę redakcyjną, dwóch użytkowników FE, redaktora bez moderacji i moderatora. Stosuj neutralne dane i zdjęcia, do których masz prawa.

## 2. Kontrole statyczne

Przykładowe polecenia z katalogu rozszerzenia w powłoce zgodnej z POSIX:

~~~sh
find Classes Configuration -name '*.php' -type f -exec php -l {} \;
php -l ext_localconf.php
node --check Resources/Public/JavaScript/explore.js
~~~

Ostatnie polecenie sprawdza przykładowy plik JavaScript; powtórz kontrolę dla pozostałych autorskich skryptów i dobierz właściwy tryb parsera dla modułów. Nie interpretuj wyniku lint jako testu poprawności logiki. Weryfikuj manifest Composer, YAML, JSON, XML, składnię Fluid oraz konfigurację routingu w uruchomionym TYPO3. Zależności i rozmiar danych mogą mieć wpływ na testy.

## 3. Scenariusze integracyjne

| Test | Działanie | Oczekiwany rezultat |
| --- | --- | --- |
| T01 Instalacja | Aktywuj rozszerzenie i jego zależności, zastosuj site set i schemat | Brak błędów inicjalizacji, dostępne moduły i ustawienia |
| T02 Routing | Otwórz listy i detale, przejdź wstecz, otwórz nieistniejący slug | Właściwe rekordy, odpowiednia obsługa błędu, brak obcych rekordów |
| T03 Taksonomia | Przygotuj kategorie, uruchom synchronizację ponownie | Stabilne klucze i brak dublowania |
| T04 Katalog | Utwórz poprawne rekordy typu miejsce, organizacja, wydarzenie | Prawidłowe relacje, lista, detal; rekord ukryty niewidoczny publicznie |
| T05 Daty | Utwórz wielodniowe i całodniowe wydarzenie, bez końca, dwa terminy i termin w dniu zmiany czasu | Prawidłowe daty, zakresy, strefa, osobne terminy |
| T06 Lokalizacja | Ustaw lokalizację katalogową, niestandardową i dziedziczoną | Właściwy adres i punkt dla każdego terminu; brak ujawnienia niedozwolonych danych |
| T07 Wyszukiwanie | Wpisz frazę, zmień filtry, sortowanie, stronę i zakres dat | Spójne wyniki, brak błędów 404 przy przesłaniu formularza |
| T08 Mapa i kalendarz | Przełącz widoki, przetestuj klaster, zmień miesiąc | Spójność z filtrami, właściwe dni i statusy; widoczna atrybucja |
| T09 Indeks | Zmień tytuł, ukryj rekord, zmień datę i odśwież indeks | Aktualizacja własnych wpisów bez naruszenia danych innych witryn |
| T10 Formularze | Wyślij fikcyjne zgłoszenie, korektę, kontakt i niedozwolony plik | Poprawna obsługa, czytelna walidacja, brak publicznej publikacji bez moderacji |
| T11 Moderacja | Przyjmij, utwórz szkic, zaakceptuj lub odrzuć | Stan kolejki, kontrolowane przygotowanie wpisu i zdjęcia, brak powtórnej decyzji |
| T12 Konto | Zarejestruj, aktywuj, zaloguj, zmień hasło i adres, odzyskaj dostęp | Prawidłowe potwierdzenia, kodowanie danych i obsługa nieaktywnego konta |
| T13 Interakcje | Zapisz wpisy w dwóch kontach, sprawdź prywatne mapy/kalendarz, usuń konto testowe | Rozdzielone prywatne dane i usunięcie powiązań konta zgodnie z procesem |
| T14 Dostęp | Sprawdź anonimowego użytkownika, redaktora i moderatora | Brak dostępu do niedozwolonych operacji i rekordów |
| T15 Retencja | Przygotuj sztuczne rekordy w różnych stanach i wieku | Oczyszczanie zgodne z regułami, nierozstrzygnięte zgłoszenia nadal kontrolowane |
| T16 Stopka i atrybucje | Otwórz witrynę z domyślnymi zasobami rozszerzenia | Poprawny układ stopki, widoczna informacja o finansowaniu i atrybucja map |
| T17 Responsywność | Użyj klawiatury, telefonu i desktopu; sprawdź brak mapy | Nawigacja, formularze i treść czytelne bez niepotrzebnych barier |
| T18 Awaria usług | Symuluj niedostępność SMTP i podkładu mapy w środowisku testowym | Czytelna obsługa awarii, brak ujawnienia danych i niekontrolowanych powtórzeń |

## 4. API i prywatność

Przykłady zapytań GET: [Mapa i wyszukiwanie](MAP_AND_SEARCH.md). Sprawdź typ odpowiedzi i kody błędów, poprawne parametry, puste wyniki, nieistniejący filtr, graniczne daty, kolejne porcje oraz utratę połączenia. Porównaj HTML z JSON i sprawdź, czy prywatne adresy, dokładne punkty, dane kolejki i innych użytkowników nie trafiają do publicznych wyników. Nie wykonuj prób ingerujących w dostępność prawdziwego portalu.

## 5. Wydajność

Porównuj te same dane i konfigurację, zapisując wersję PHP, TYPO3, bazy i zależności, środowisko, liczbę rekordów, zakres zapytań, liczbę powtórzeń i warunki cache. Osobno mierz listy, mapę, kalendarz i indeksowanie. Przy większych danych sprawdź koszt filtrów, porcji i obsługi wielu terminów. Odnotuj testy niewykonane oraz przyczyny. Nie przenoś wyników uzyskanych lokalnie na środowisko produkcyjne bez pomiarów.

## 6. Zakres weryfikacji wersji 1.0.0

Zaliczono 11 zestawów testów offline (10 PHP i jeden JavaScript) oraz kontrole składni i spójności plików. Zestawy obejmują m.in. SQLite w pamięci, prywatność lokalizacji, sesje, usuwanie kont, API, terminy, kalendarz, SEO, stopkę i konfigurację odbiorcy poczty.

Testy offline nie obejmują pełnej instalacji od zera ani pełnej integracji z bazą, przeglądarką i SMTP. Scenariusze T01-T18 stanowią instrukcję testowania konkretnego wdrożenia, a nie wykaz zaliczonych prób. Dla każdej próby rejestruj środowisko, wersje, dane wejściowe, wynik oczekiwany, wynik rzeczywisty i status. Wydajność dla większych katalogów, koszt zapytań i współbieżność należy ocenić na podstawie pomiarów dla własnych danych.

## 7. Uruchamianie testów offline

Syntetyczne próby w Tests/Offline/ nie uruchamiają TYPO3, nie korzystają z produkcyjnej bazy ani SMTP. Uruchom z katalogu rozszerzenia; dla testów PHP wymagających TYPO3 wskaż autoloader odizolowanego, zgodnego środowiska. Testy SQLite korzystają wyłącznie z pamięci procesu.

Poniżej TYPO3_AUTOLOAD i BOOTSTRAP_PACKAGE to przykładowe ścieżki względem katalogu rozszerzenia. Ustaw je zgodnie z położeniem autoloadera i Bootstrap Package w instalacji testowej.

~~~sh
TYPO3_AUTOLOAD=../test-project/vendor/autoload.php
BOOTSTRAP_PACKAGE=../test-project/vendor/bk2k/bootstrap-package
php Tests/Offline/check-search-api.php
php Tests/Offline/check-place-location.php
php Tests/Offline/check-mail-recipient.php
php Tests/Offline/check-event-update.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-event-sql.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-detail-links.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-seo-metadata.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-account-session.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-account-erasure.php "$TYPO3_AUTOLOAD"
php Tests/Offline/check-public-release.php "$TYPO3_AUTOLOAD" "$BOOTSTRAP_PACKAGE"
node Tests/Offline/check-event-calendar.js
~~~

Test stopki obejmuje warianty zasobów opcjonalnych i obecność ikon w zależności, jeżeli podano jej katalog. Test odbiorcy poczty nie nawiązuje połączenia SMTP. Testy nie zastępują scenariuszy integracyjnych.

## Informacja licencyjna

Testowanie polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
