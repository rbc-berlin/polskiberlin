<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Odtworzenie witryny

[Indeks](README.md) | [Instalacja](INSTALLATION.md) | [Konfiguracja](CONFIGURATION.md)

Rozróżniamy trzy operacje:

1. **Instalacja rozszerzenia:** kod, zależności i schemat DB, bez stron i rekordów.
2. **Odtworzenie funkcjonalnej witryny:** struktura stron i folderów, konfiguracja Site Set, routing, kategorie, FAL, role i usługi. Można wykonać ręcznie na pustej bazie.
3. **Przeniesienie zawartości portalu:** osobna, autoryzowana migracja treści, katalogów, plików i ewentualnie innych danych. Nie jest częścią wydania źródłowego.

## 1. Drzewo stron

Utwórz root site, przypisz język domyślny i Site Set. `PortalPages::bySlug()` pobiera bezpośrednie dzieci root page oraz dzieci `/dzielnica`. Zachowaj strukturę i dokładne slugi (nie muszą mieć tych samych UID co istniejący portal).

~~~text
/                                  strona główna
  /dzielnica                      indeks dzielnic
    /dzielnica/mitte              ... 12 stron dzielnic
  /wydarzenia                     lista wydarzeń
  /wydarzenie                     strona szczegółu (ukryj w menu)
  /organizacje                    lista organizacji
  /organizacja                    szczegół (ukryj w menu)
  /miejsca                        lista miejsc
  /miejsce                        szczegół (ukryj w menu)
  /szukaj                         wyszukiwarka
  /mapa                           mapa katalogowa
  /kalendarz                      kalendarz
  /dodaj                          nowe wpisy i korekty
  /kontakt                        kontakt i zgłaszanie błędów
  /login                          logowanie i linki potwierdzające
  /rejestracja                    rejestracja
  /konto                          prywatny panel
  /o-nas                          informacja
  /informacje-prawne               informacja prawna
  /dofinansowanie                 opis finansowania
  /polityka-prywatnosci           polityka prywatności
  /regulamin                      regulamin
  /faq                            pytania i odpowiedzi
  Dane                            foldery, poza menu
~~~

Zwykłe strony z doktype 1, nie przekierowania, dla technicznych widoków portalu. Ukrycie w menu nie oznacza wyłączenia dostępu. Zawartość informacyjną utwórz jako standardowe Content Elements. Dodaj teksty tytułów i wprowadzeń. Strony szczegółów powinny mieć normalny dostęp dla routingu Extbase; same rekordy kontrolują swoją dostępność.

### Dzielnice

Pod `/dzielnica` utwórz bezpośrednie dzieci z końcówką sluga równą poniższemu kodowi i przypisz każdemu `tx_polskiberlin_district_code`:

| Kod | Nazwa |
| --- | --- |
| mitte | Mitte |
| friedrichshain-kreuzberg | Friedrichshain-Kreuzberg |
| pankow | Pankow |
| charlottenburg-wilmersdorf | Charlottenburg-Wilmersdorf |
| spandau | Spandau |
| steglitz-zehlendorf | Steglitz-Zehlendorf |
| tempelhof-schoeneberg | Tempelhof-Schöneberg |
| neukoelln | Neukölln |
| treptow-koepenick | Treptow-Köpenick |
| marzahn-hellersdorf | Marzahn-Hellersdorf |
| lichtenberg | Lichtenberg |
| reinickendorf | Reinickendorf |

Backend layout `district` zapewnia układ sekcji. Dodaj właściwe elementy treści z pluginami dzielnicowymi. Zwykłe podstrony redakcyjne mają opcję dziedziczenia dzielnicy lub ręczne przypisanie / wyłączenie. [Taksonomia](TAXONOMY.md).

## 2. Pluginy i prezentacja

Zarejestrowano `CatalogController` w `ext_localconf.php`:

| Plugin | Akcja | Strona / CType |
| --- | --- | --- |
| EventList | listEvents | /wydarzenia, polskiberlin_eventlist |
| EventDetail | showEvent | /wydarzenie, polskiberlin_eventdetail |
| OrganizationList | listOrganizations | /organizacje, polskiberlin_organizationlist |
| OrganizationDetail | showOrganization | /organizacja, polskiberlin_organizationdetail |
| PlaceList | listPlaces | /miejsca, polskiberlin_placelist |
| PlaceDetail | showPlace | /miejsce, polskiberlin_placedetail |
| DistrictStatistics | statistics | element treści na stronie dzielnicy, polskiberlin_districtstatistics |
| DistrictRecordList | districtList | element treści, polskiberlin_districtrecordlist |

Pierwsze sześć jest wywoływane automatycznie przez CASE `lib.polskiberlin.catalog` po slugu, nie trzeba ich duplikować w treści stron. Dwa ostatnie są dostępne w wyborze elementów treści (TCA override `tt_content.php`) i mają FlexForm. Statystyki i listy dotyczą bieżącej dzielnicy. Można umieścić kilka list z wyborem typu, limitu prezentacji, sortowania i zakresu; ustawienia odczytaj z formularza FlexForm. Wyszukiwarka, mapa, kalendarz, formularze i konta są obsługiwane przez `PortalPageProcessor`, odpowiadające partiale i middleware na technicznych slugach, nie przez kolejne ogólne pluginy.

## 3. Foldery i routing

Utwórz foldery (doktype 254) dla każdego katalogu: wydarzenia, organizacje i miejsca. Dodatkowe: taksonomia, zgłoszenia, konta FE, interakcje i indeks. Dzieci IRRE przechowuj we właściwym magazynie rodzica. UID przypisz w Site Settings zgodnie z [tabelą ustawień](CONFIGURATION.md#2-site-settings). Przypisz route enhancerom trzy nowe UID stron szczegółów, pozostawiając slug mapper i właściwy typ pluginu. Sprawdź przykładowy link z listy do rekordu i powrót.

## 4. Inicjalizacja

1. Utwórz grupę FE w folderze kont, wpisz UID. Przygotuj publiczny i niepubliczny FAL, role redaktora, category mount i DB mount.
2. Uruchom podgląd taksonomii, zatwierdź synchronizację w odpowiednim PID. Nie importuj istniejących UID kategorii. [Taksonomia](TAXONOMY.md).
3. Zapisz przykładową fikcyjną organizację i miejsce, zwiąż je, utwórz wydarzenie z terminem. Publikuj po walidacji.
4. Odśwież indeks, sprawdź wyszukiwanie, linki, widoki kalendarza i mapy.
5. Skonfiguruj pocztę, strony prawne, bezpieczeństwo oraz zadania okresowe. Uzupełnij SEO i mapy XML. Sprawdź widoczność informacji o dofinansowaniu i atrybucji map.

## 5. Zakres instalacji i migracji treści

Pakiet zawiera słownik kategorii, geometrię dzielnic i szablony. Nie zawiera gotowego importu drzewa stron, rekordów i treści witryny; strukturę i ustawienia należy utworzyć zgodnie z niniejszą instrukcją. Przy migracji istniejącej witryny przenieś jej uprawnione dane odrębnym mechanizmem, uwzględniając mapowanie UID, prawa do materiałów, FAL i prywatność. Po konfiguracji sprawdź routing, moduły, pocztę i atrybucję zgodnie z [Testowanie](TESTING.md).

## Informacja licencyjna

Odtworzenie witryny polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
