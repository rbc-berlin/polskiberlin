<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Mapa i wyszukiwanie

[Dokumentacja](README.md) | [Konfiguracja](CONFIGURATION.md) | [Taksonomia](TAXONOMY.md)

## 1. Wspólny mechanizm

Wyszukiwarka obejmuje wydarzenia, organizacje, miejsca oraz artykuły i strony redakcyjne. Wspólny stan filtrów jest wykorzystywany przez widok wyników, mapę i kalendarz. Strony katalogowe ograniczają domyślny typ rekordu. Dane kalendarza prezentują terminy wydarzeń, nie wyłącznie rekordy nadrzędne.

- Wyszukiwanie tekstowe współpracuje z ke_search; końcowe wyniki uwzględniają widoczność i zakres witryny.
- Filtry obejmują dzielnicę, temat, typ, odbiorców, format, cenę, dostępność i daty, zależnie od widoku i rodzaju wpisu.
- Lista wyników jest stronicowana po 12 pozycji. Mapa i kalendarz pobierają oddzielne projekcje z porcjowaniem do 1000 elementów.
- Przejście między widokami zachowuje stan, o ile odpowiedni filtr ma zastosowanie do widoku. Wspólny adres URL ułatwia udostępnienie wyszukiwania.
- Dla wydarzeń zakres nadchodzących i archiwalnych odnosi się do terminów, a nie do daty utworzenia rekordu.

## 2. Mapa

MapLibre GL JS inicjalizuje warstwę mapy z konfigurowalnego stylu OpenFreeMap. Mapa dzielnic wykorzystuje uproszczone granice Berlina zapisane w `Resources/Private/Geography/districts.json`. Na mapie katalogu pojawiają się tylko dane z dopuszczonymi współrzędnymi. Punkty mogą być grupowane w klastry.

Granice dzielnic nie są usługą geokodowania ani aktualną urzędową granicą katastralną. Są przekształconą kopią zestawu ALKIS Berlin - Bezirke, z Geoportal Berlin, na licencji Datenlizenz Deutschland - Namensnennung - Version 2.0. Źródło: [rekord zestawu](https://www.arcgis.com/home/item.html?id=9f5d82911d4545c4be1da8cab89f21ae), [licencja](https://www.govdata.de/dl-de/by-2-0).

Mapa dzielnic w wersji 1.0.0 zawiera atrybucję źródła, licencji, URI i zmian. Administrator powinien zapewnić widoczną atrybucję podkładu mapowego i źródeł stylu zgodnie z ich warunkami. Podkład korzysta z danych OpenStreetMap ([© OpenStreetMap contributors](https://www.openstreetmap.org/copyright)) i technologii OpenMapTiles/OpenFreeMap. Szczegóły: [THIRD_PARTY_NOTICES.md](../THIRD_PARTY_NOTICES.md). W konfiguracji własnej witryny zweryfikuj kompletność atrybucji we wszystkich widokach, także mobilnych, oraz warunki aktualnie używanego stylu, kafli i fontów.

Współrzędne w konfiguracji rekordu ustala redaktor, m.in. przez wybór punktu na mapie. Nie zastosowano automatycznego masowego geokodowania. Adres prywatny nie jest publikowany przy ukrytej widoczności. Wariant przybliżony redukuje dokładność współrzędnych i nie ujawnia szczegółowego adresu. Brak punktu nie powinien wykluczyć wpisu z listy tekstowej.

## 3. Kalendarz

FullCalendar korzysta z terminów i statusów wydarzeń. Widoki miesięczny, dzienny i roczny oraz lista terminów mają wspólne filtry. Dni bez godzin są reprezentowane jako terminy całodniowe. Koniec całodniowego terminu w danych kalendarza jest wyłączny (następny dzień); w formularzu redakcyjnym ostatni dzień jest włączny. Daty lokalne odnoszą się do Europe/Berlin.

Wydarzenie może mieć wiele terminów i miejsca różne dla poszczególnych terminów. Odwołanie lub przełożenie należy oznaczyć statusem, nie przez zmianę znaczenia dat. Szczegóły: [model danych](DATA_MODEL.md).

## 4. Publiczne API

Punkt końcowy działa na stronie wyszukiwarki bieżącej witryny. Przykłady względem katalogu głównego witryny:

~~~text
/szukaj?api=v1&mode=search&q=koncert
/szukaj?api=v1&mode=map&kinds=place&projection=map
/szukaj?api=v1&mode=calendar&from=2026-09-01&to=2026-09-30
/szukaj?api=v1&mode=month&anchor=2026-09-01
~~~

Metoda GET, wynik JSON. Tryby: `search`, `map`, `calendar`, `month`. Parametry niepasujące do widoku mogą być pomijane. Wartości wielokrotne przekazuj jako listę rozdzieloną przecinkami, z kodowaniem URL.

| Parametr | Znaczenie |
| --- | --- |
| q | Fraza tekstowa |
| kinds | event, organization, place, page |
| district | Stabilny kod dzielnicy |
| topic, categoryType, audience | Klucze kategorii taksonomii |
| format | onsite, online, hybrid |
| price | free, paid, donation |
| access | yes, partial, no |
| sort | auto, name, featured |
| range | upcoming, archive, all |
| from, to | YYYY-MM-DD, włącznie; maksymalny przedział 366 dni |
| bbox | west,south,east,north w WGS84 |
| p | Numer strony wyników |
| view, anchor, panel | Stan widoku kalendarza lub panelu |
| projection | both (domyślnie), list, map, calendar |
| overlayOffset | Przesunięcie kolejnej porcji mapy lub kalendarza |
| monthAnchor | Dodatkowe podsumowanie miesiąca w trybie search |

Używaj `categoryType` zamiast starszego aliasu `type`, ponieważ TYPO3 używa nazwy type również do wyboru typu strony.

Odpowiedź wyszukiwania zawiera m.in. wersję, stan zapytania, podsumowania i facety, `items`, `mapFeatures`, `calendarOccurrences` oraz `pagination`. `overlayNext` wskazuje kolejne przesunięcie dla mapy lub kalendarza; `limited` sygnalizuje ograniczenie wyników. Opcjonalne `monthSummary` zawiera miesięczne podsumowanie. Tryb month zwraca podsumowanie dni i agendę. Należy tolerować brak elementów pominiętych przez projekcję oraz rozszerzenia odpowiedzi w przyszłości.

Błędy obsługuj przez status HTTP, nie zakładając zawsze obecności wyników: 400 (nieprawidłowe zapytanie), 405 (metoda), 422 (zbyt szeroki zakres), 429 (limit), 503 (chwilowa niedostępność). Nie ponawiaj automatycznie niepoprawnego zapytania. Nie interpretuj chwilowego braku odpowiedzi jako braku rekordów. API nie jest gwarantowaną usługą masowego eksportu.

Prywatne widoki mapy i kalendarza konta korzystają z odrębnych żądań w zakresie zalogowanego użytkownika. Nie używaj ich jako publicznego API.

## 5. Indeksowanie

Własne typy indeksu: `polskiberlin_event`, `polskiberlin_organization`, `polskiberlin_place`, `polskiberlin_page`. Indeks dotyczy skonfigurowanego folderu indeksu i języka portalu. Przy zmianach rekordów mechanizm kolejki aktualizuje własne wpisy indeksu; pełne uzgodnienie odświeża także zmiany zależne od upływu czasu. Zwykłe strony nie muszą mieć przypisania do dzielnicy.

Polecenie administracyjne `polskiberlin:search:refresh` ma tryby pełnego odświeżenia, `--pending` i `--status`. Nie czyść globalnie tabeli indeksu. W razie problemów sprawdź konfigurację i [procedury utrzymania](MAINTENANCE.md).

Przy adaptacji portalu do innego miasta zastąp źródło granic, atrybucję, kody dzielnic, domyślne centrum mapy, filtrowanie i konfigurację witryny konsekwentnie. Nie wystarczy zmienić nazwy miasta w interfejsie.

## Informacja licencyjna

Mapa i wyszukiwanie polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
