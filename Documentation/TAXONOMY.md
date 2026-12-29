<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Taksonomia

[Indeks](README.md) | [Model danych](DATA_MODEL.md) | [Odtworzenie witryny](PORTAL_SETUP.md)

## Słownik

Źródło prawdy: `Resources/Private/Taxonomy/categories.json` - 477 wpisów łącznie z korzeniem i gałęziami, w aktualnym pliku. `TaxonomyDictionary` weryfikuje prawidłowe identyfikatory i relacje rodzic-dziecko. `sys_category.tx_polskiberlin_key` jest stabilnym, unikalnym kluczem, niezależnym od UID oraz polskiej etykiety. Rodzic elementu z kropką to klucz bez ostatniego członu; gałęzie mają rodzica polskiberlin.

| Klucz gałęzi | Znaczenie |
| --- | --- |
| polskiberlin | korzeń |
| topics | tematy wspólne |
| event_types | typy wydarzeń |
| organization_types | typy organizacji i firm |
| place_types | typy miejsc |
| audiences | grupy odbiorców |

Tematy obejmują m.in. muzykę, kulturę, edukację, społeczność, rodzinę, pracę, gastronomię, język, historię, pomoc, sport, film, usługi, zdrowie, religię i media. Typ mówi, *czym* jest rekord, temat - *czego* dotyczy, odbiorcy - komu służy. Typy i tematy nie są wymienne.

Przykładowe rzeczywiste klucze słownika: `topics.music`, `topics.music.muzyka_klasyczna`, `topics.music.jazz_i_blues`. Etykietę można poprawić bez zmiany klucza. Nazwy nie zawierają prywatnych identyfikatorów. Nie wpisuj UID innej instalacji w kod.

### Przypisania i filtrowanie

- Event: jeden typ wydarzenia przed publikacją; wspólne tematy (do 5) i odbiorcy (do 15).
- Place/Organization: typ główny i ewentualne typy dodatkowe, tematy (do 10), odbiorcy.
- Strony redakcyjne: opcjonalne tematy w `tx_polskiberlin_search_topics`. Rekordy nie powinny wskazywać kategorii spoza dozwolonej gałęzi i magazynu.
- Filtry w UI i API używają lokalnych UID kategorii (zobacz [API](MAP_AND_SEARCH.md)). Stabilny klucz identyfikuje kategorię przy synchronizacji i przenosinach, a nie publiczny niezmienny URI. `SearchTaxonomy` ogranicza kategorie do właściwego drzewa.

## Odtworzenie struktury

1. Utwórz folder sys_category pod root witryny i przypisz jego PID do `polskiberlin.taxonomy.storagePid`.
2. Upewnij się, że schema TYPO3 zawiera `tx_polskiberlin_key` i jego unikalny indeks.
3. Jako administrator w Sites otwórz moduł Taksonomia polski.berlin (`polskiberlin_taxonomy`). Najpierw wykonaj podgląd: do utworzenia, aktualizacji, przypisania kodów stron dzielnic oraz ewentualne problemy.
4. Po sprawdzeniu magazynu i konfliktów uruchom synchronizację. `TaxonomySynchronizer::synchronize()` rozpoznaje rekordy po kluczu, rodzicu i magazynie, tworzy brakujące w kolejności hierarchii i koryguje rozpoznane zmiany. Nie jest globalnym resetem kategorii.
5. Ponów podgląd; spójna konfiguracja nie powinna wykazywać kolejnych planowanych zmian. Sprawdź kategorię główną i Category Mount redakcji, następnie zapisz fikcyjny katalogowy rekord i odśwież indeks.

Synchronizacja korzysta ze stabilnych kluczy; nie wymaga importowania UID z innej instalacji. Nie twórz równoległego korzenia z tymi samymi kluczami.

## Dzielnica

Własna taksonomia i kod dzielnicy to różne mechanizmy. Lista dwunastu stabilnych kodów znajduje się w `PortalScope::DISTRICTS` oraz [strukturze witryny](PORTAL_SETUP.md#dzielnice). Kod pola strony technicznej musi odpowiadać rzeczywistemu kodowi. Miejsca i lokalizacje zdarzeń mają pole district; organizacje mają dzielnice działalności oraz relacje z miejscami. Publiczne filtry uwzględniają tylko dozwolone dane lokalizacji.

Dla standardowej strony redakcyjnej `tx_polskiberlin_district_assignment` ma trzy tryby: pusta wartość oznacza automatyczne dziedziczenie z gałęzi dzielnicy, `none` wyłącza przypisanie, a ręczny kod dzielnicy nadpisuje dziedziczenie. `PageDistrict` rozwiązuje przypisanie na podstawie wpisu i drzewa. Strona poza drzewem dzielnic bez ręcznego przypisania nie otrzymuje go automatycznie.

## Rozbudowa słownika

Dodanie lub zmiana kategorii powinna być decyzją administracyjną i programistyczną. Zaktualizuj słownik z nowym unikalnym kluczem (małe litery ASCII, cyfry, podkreślenia; kropki wyznaczają hierarchię), zachowaj istniejące klucze, zweryfikuj rodzica. Jeśli zmiana wymaga przeniesienia lub usunięcia kategorii, zaplanuj migrację relacji - synchronizator nie służy do automatycznego usuwania historycznych danych. Uruchom podgląd na kopii testowej, sprawdź filtry, TCA, wyszukiwanie oraz uprawnienia; po akceptacji odtwórz indeks. Nowej gałęzi nie dodawaj bez zmiany reguł walidacji. [Rozwój](DEVELOPMENT.md).

## Informacja licencyjna

Taksonomia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
