<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Rozwijanie rozszerzenia

[Dokumentacja](README.md) | [Architektura](ARCHITECTURE.md) | [Testowanie](TESTING.md)

## 1. Środowisko programisty

Rozszerzenie implementuje site package oraz funkcjonalności katalogu polonijnego dla TYPO3 14.3. Rozwijaj je w osobnej instalacji Classic lub Composer zgodnie z [instalacją](INSTALLATION.md). Używaj fikcyjnych rekordów, lokalnego odbiornika testowych wiadomości, niezależnej bazy i odizolowanego storage.

Przed zmianami zidentyfikuj stan zależności i wykonaj odizolowane środowisko testowe. Nie modyfikuj TYPO3 Core ani bibliotek zewnętrznych w celu obejścia problemu. Nie przenoś konfiguracji zawierającej hasła lub danych portalu do pakietu rozszerzenia.

## 2. Miejsca rozwoju

| Katalog lub plik | Zastosowanie |
| --- | --- |
| Classes/ | PHP: kontrolery, serwisy, domena, middleware, backend, CLI, integracje |
| Configuration/TCA/ | Rekordy, pola i formularze backendowe |
| Configuration/Sets/SitePackage/ | Integracja z renderowaniem, site set, ustawienia |
| Configuration/Services.yaml | Rejestracja i konfiguracja usług |
| Resources/Private/Templates/, Partials/, Layouts/ | Fluid i widoki aplikacji |
| Resources/Public/ | CSS, JavaScript, ikony i statyczne zasoby |
| ext_tables.sql | Deklarowany schemat własnych tabel i dodatkowych pól |
| composer.json | Manifest, zgodność i zależności rozszerzenia |

Zachowuj odpowiedzialności warstw. Przed implementacją nowej funkcji sprawdź istniejący mechanizm zakresu witryny, autoryzacji, projekcji publicznej, dostępu do danych i aktualizacji indeksu. Nie duplikuj ich w osobnym kontrolerze ani skrypcie pozbawionym tych zabezpieczeń.

## 3. Zmiany w modelu danych

Zmiany schematu wymagają skoordynowania deklaracji SQL, TCA, walidacji, relacji, resolverów, filtrów, indeksu i renderowania. Dla nowych pól rozważ domyślne wartości, zachowanie dawnych rekordów, migracje, lokalizację językową i prywatność. Nie używaj UID właściwych jednej instalacji jako identyfikatorów przenośnych.

Taksonomia opiera się na kluczach stabilnych. Nie zmieniaj klucza używanego przez indeks i filtry jedynie dla zmiany etykiety. Przy nowych kategoriach przeanalizuj mechanizm synchronizacji, rodzica i typ wskazywanego rekordu.

## 4. Interfejsy publiczne i frontend

Przy zmianach API zachowuj zgodność parametrów i odpowiedzi, stosuj walidację oraz parsowanie wartości, uwzględnij paginację. Rozdziel dane publiczne i prywatne, a przy nowych polach geograficznych zweryfikuj HTML, API, mapę i interakcje konta. Nie umieszczaj danych osobowych w pamięci podręcznej publicznej odpowiedzi.

Szablony są oparte na Fluid TYPO3. Edytuj istniejące szablony, partiale i zasoby CSS/JS, zachowując mechanizm site set i Bootstrap Package. Sprawdź małe ekrany, klawiaturę, dostępne nazwy elementów, czytelność i zachowanie bez mapy. Formalna ocena zgodności z WCAG wymaga odrębnego audytu dostępności.

Biblioteki mapy i kalendarza są komponentami zewnętrznymi. Aktualizuj je w sposób kontrolowany, zachowaj oryginalne licencje i porównaj API oraz wymagania przeglądarek. Sprawdź atrybucję mapy i pochodzenie nowych zasobów graficznych.

## 5. Styl i licencje

Kod autorski rozszerzenia ma licencję GPL-2.0-or-later. W nowych plikach stosuj właściwe komentarze licencyjne, zachowując autorstwo, informacje o prawach i dofinansowaniu dla rezultatów projektu 2026. Przy kolejnych pracach nie przypisuj autorstwa z góry innym osobom. Dokumentacja samodzielna jest dostępna na CC BY 4.0, a fragmenty kodu zachowują właściwą licencję. Dla formatów bez komentarzy używaj odpowiednich plików towarzyszących. Szczegóły: [LICENSING.md](../LICENSING.md).

Nie obejmuj licencją własną komponentów zewnętrznych i znaków towarowych. Zachowuj informacje o dofinansowaniu oraz odnotuj istotne zmiany w dokumentacji i [rejestrze zmian](../CHANGELOG.md). W kodzie i tekstach projektu zachowuj kodowanie UTF-8 i stosuj standardowy łącznik.

## 6. Weryfikacja zmian

- Sprawdź składnię PHP, JavaScript, YAML, JSON, XML/XLIFF i poprawność konfiguracji Fluid.
- Porównaj zmianę schematu z działającą bazą testową.
- Wykonaj scenariusze funkcjonalne i negatywne istotne dla danej zmiany, w tym uprawnień, dostępności danych, prywatności i indeksowania.
- Zaktualizuj właściwe rozdziały dokumentacji i odnotuj ograniczenia.
- Zweryfikuj zgodność Classic i Composer; przy zmianie zależności odnotuj wymagania i licencje.
- Nie zakładaj, że poprawny lint stanowi test logiki lub wdrożenia.

Zobacz [testowanie](TESTING.md) i [diagnostykę](TROUBLESHOOTING.md).

## Informacja licencyjna

Rozwijanie rozszerzenia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
