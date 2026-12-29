<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Komponenty zewnętrzne i atrybucje

Wykaz komponentów, danych i usług zewnętrznych w polskiberlin 1.0.0. Licencja autorskiego kodu rozszerzenia nie zastępuje odrębnych licencji i oznaczeń osób trzecich.

## Dystrybucje w rozszerzeniu

| Składnik | Licencja i atrybucja | Lokalizacja |
| --- | --- | --- |
| FullCalendar Standard 6.1.20, w tym polska lokalizacja | MIT, Copyright (c) 2021 Adam Shaw; zachować również oryginalne nagłówki dystrybucji (w tym 2024). | [LICENSE.md](Resources/Public/Vendor/fullcalendar-6.1.20/LICENSE.md), index.global.min.js, pl.global.min.js |
| MapLibre GL JS 6.0.0 | BSD-3-Clause, Copyright (c) 2023 MapLibre contributors. W oryginale zachowano także oznaczenia Mapbox GL JS v1.13 i wcześniejszych (BSD-3-Clause, Copyright (c) 2020 Mapbox), glfx.js (MIT, Copyright (C) 2011 Evan Wallace) i d3-color (BSD-3-Clause, Copyright 2010-2016 Mike Bostock). | [LICENSE.txt](Resources/Public/Vendor/maplibre-6.0.0/LICENSE.txt) i cztery pliki dystrybucyjne .mjs/.css |

Repozytoria źródłowe: [FullCalendar](https://github.com/fullcalendar/fullcalendar) (6.1.20) oraz [MapLibre GL JS](https://github.com/maplibre/maplibre-gl-js) (6.0.0). Pliki dystrybucji bibliotek oraz ich licencje nie są modyfikowane przez polskiberlin. Biblioteki MIT/BSD zachowują własne licencje. Opcjonalne pliki source map, do których odsyła dystrybucja MapLibre, nie są częścią pakietu; mogą być potrzebne podczas debugowania.

## Zależności środowiska (nie dołączone do kodu rozszerzenia)

| Składnik | Licencja według deklaracji dostawcy | Uwagi |
| --- | --- | --- |
| TYPO3 CMS Core i Redirects, 14.3 | GPL-2.0-or-later | Zależności composer; zachować odrębne licencje TYPO3 oraz jego własnych zależności. |
| Bootstrap Package ^16.0 | MIT, Copyright (c) 2014 Benjamin Kott | Wymagany pakiet. [Oryginalny tekst MIT](LICENSES/Bootstrap-Package-MIT.txt). |
| ke_search ^7.5 | GPL-2.0+ (odpowiednik GPL-2.0-or-later) | Zależność wyszukiwania. |
| sf_register ^14.0.4 | GPL-2.0-or-later | Zależność modułu kont; [dokumentacja dostawcy](https://docs.typo3.org/p/evoweb/sf-register/main/en-us/). |
| PHP ^8.2 | Odrębna licencja środowiska PHP | Nie jest częścią rozszerzenia. |
| Bootstrap 5.3.8 | MIT, Copyright 2011-2025 The Bootstrap Authors | Odrębny pakiet Bootstrap Package; https://github.com/twbs/bootstrap/blob/main/LICENSE. |
| PhotoSwipe i PhotoSwipe Lightbox 5.4.4 | MIT, Dmytro Semenov | Odrębny pakiet, używane przez Image.html; https://github.com/dimsemenov/PhotoSwipe. |
| PhotoSwipe Dynamic Caption Plugin 1.2.7 | MIT, Dmitry Semenov (tekst licencji 2021, nagłówek dystrybucji 2022) | https://github.com/dimsemenov/photoswipe-dynamic-caption-plugin/blob/main/LICENSE. |
| Popper Core 2.11.8 | MIT według nagłówka dystrybucji | Odrębny składnik pakietu Bootstrap Package. |
| CookieConsent | Składnik Bootstrap Package; obowiązują warunki konkretnej dystrybucji. | Nie jest dołączony do rozszerzenia polskiberlin. Przy użyciu lub redystrybucji należy sprawdzić oznaczenia wersji pakietu. |
| BootstrapPackageIcon | Składnik Bootstrap Package (licencja pakietu MIT); odrębne prawa do poszczególnych SVG marek. | Ikony ładowane z zależności, nie są dołączone do polskiberlin. |

Wersje bibliotek pochodzących z Bootstrap Package w tabeli odpowiadają dystrybucji Bootstrap Package 16.0.1. Faktycznie używane komponenty zależą od zainstalowanej wersji pakietu; stosuj odpowiadające jej warunki i informacje licencyjne.

Szablon Resources/Private/Partials/ContentElements/Media/Type/Image.html jest pochodny względem szablonu Bootstrap Package o tej samej ścieżce. Zachować MIT i atrybucję Benjamin Kott dla materiału pierwotnego; własne zmiany polski.berlin oznaczono GPL-2.0-or-later. Powiązane zasoby PhotoSwipe i Bootstrap Package są ładowane z ich własnego rozszerzenia.

## Mapy i dane

### Geometria dzielnic

Plik Resources/Private/Geography/districts.json przechowuje uproszczone ścieżki SVG dwunastu dzielnic na podstawie warstwy z danymi z 31.12.2017. Dane zostały przekształcone i uproszczone na potrzeby aplikacji:

- Wymagana nazwa źródła: Geoportal Berlin / ALKIS Berlin - Bezirke.
- Licencja danych: Datenlizenz Deutschland - Namensnennung - Version 2.0 (SPDX: DL-DE-BY-2.0; dl-de/by-2-0).
- Tekst licencji: https://www.govdata.de/dl-de/by-2-0.
- Rekord użytej warstwy: https://www.arcgis.com/home/item.html?id=9f5d82911d4545c4be1da8cab89f21ae.
- Usługa źródłowa: https://services2.arcgis.com/jUpNdisbWqRpMo35/arcgis/rest/services/Berlin_Bezirksgrenzen/FeatureServer/0.
- Aktualny katalog urzędowy: https://daten.berlin.de/datensaetze/alkis-berlin-bezirke-wfs-ced31d7d (odrębny zbiór, dl-de-zero-2.0; nie zmienia licencji użytych danych z 2017 r.).

Atrybucja do wykorzystania przy redystrybucji i wyświetlaniu: Geoportal Berlin / ALKIS Berlin - Bezirke, dl-de/by-2-0 (https://www.govdata.de/dl-de/by-2-0), dane zmienione (uproszczone i przekształcone do SVG); https://www.arcgis.com/home/item.html?id=9f5d82911d4545c4be1da8cab89f21ae.

Podpis mapy dzielnic w wersji 1.0.0 zawiera źródło, licencję z linkiem, URI użytej warstwy i informację o zmianach. Te oznaczenia należy zachować przy redystrybucji oraz wyświetlaniu danych.

### Podkład mapowy

OpenFreeMap (projekt MIT) udostępnia usługę zdalną; konfiguracja domyślna: https://tiles.openfreemap.org/styles/liberty. Dane OpenStreetMap są objęte ODbL 1.0; OpenMapTiles deklaruje BSD-3-Clause dla kodu i CC-BY-4.0 dla kartografii i wizualnego projektu schematu (https://github.com/openmaptiles/openmaptiles/blob/master/LICENSE.md). Należy zapewnić widoczną atrybucję OpenFreeMap, OpenMapTiles i OpenStreetMap zgodnie z https://openfreemap.org/ oraz https://www.openstreetmap.org/copyright. Kafelki, styl Liberty i fonty mapowe są dostarczane zdalnie, a nie dystrybuowane z rozszerzeniem. Administrator powinien sprawdzić aktualne warunki stylu, ikon, fontów i kafelków oraz kompletność atrybucji we wszystkich widokach mapy, w tym mobilnych i w selektorze backendu.

## Grafiki, znaki i fonty

| Materiał | Pliki | Stan |
| --- | --- | --- |
| Identyfikacja portalu | Images/polski-berlin.webp, Images/Responsive/logo-230.webp, Icons/favicon.ico | CC-BY-4.0 w zakresie przysługujących praw. Autorzy: zespół projektu polski.berlin (twórczy wkład człowieka, z wykorzystaniem narzędzi AI); posiadacz praw: Roter Ballonchen-Club e.V. Zob. pliki .license, LICENSING.md i COPYRIGHT.md. |
| Ikony układów i rozszerzenia | Icons/BackendLayouts/example.svg, Icons/Extension.svg | Autorskie schematy graficzne SVG bez znaków towarowych; GPL-2.0-or-later. |
| Ikony interfejsu | Resources/Private/Partials/Page/Portal/Icon.html | Sześć autorskich prostych rysunków wektorowych; GPL-2.0-or-later. |
| TikTok | Resources/Private/Templates/Catalog/Detail.html | Nazwa TikTok jest etykietą odnośnika identyfikującego usługę, bez osadzonego logo. |
| Pozostałe profile społecznościowe | EXT:bootstrap_package/Resources/Public/Icons/BootstrapPackageIcon/{platform}.svg | Ikony udostępniane przez Bootstrap Package; licencje i warunki użycia znaków określa ich pochodzenie. Nie są dystrybuowane ani licencjonowane przez polskiberlin. |

Ścieżki Images/ i Icons/ w tabeli oznaczają odpowiednie podkatalogi Resources/Public/. CSS korzysta z systemowych rodzin Segoe UI, Arial, Georgia, Times New Roman i system-ui; pakiet nie redystrybuuje fontów. Karty społecznościowe tworzone niezależnie od rozszerzenia podlegają warunkom wykorzystanych w nich materiałów.

### Ikony platform społecznościowych

Rozszerzenie odwołuje się do ikon facebook.svg, instagram.svg, youtube.svg, linkedin.svg, mastodon.svg, x.svg, bluesky.svg, threads.svg, telegram.svg i whatsapp.svg dostarczanych przez [Bootstrap Package](https://github.com/benjaminkott/bootstrap_package). Licencja MIT pakietu nie przesądza o indywidualnych licencjach grafik marek ani o prawach do znaków towarowych. Nie przypisuje się tym ikonom jednolitej licencji Font Awesome ani MIT. Przed redystrybucją całego stosu lub samych ikon należy ustalić ich indywidualne źródła i licencje; przy wyświetlaniu przestrzegać warunków użycia odpowiednich znaków. Odnośniki identyfikują wyłącznie usługi, nie sugerują partnerstwa.

## Szkielet Site Package

Kod szkieletu Site Package pochodzi z [TYPO3 Sitepackage Builder](https://github.com/benjaminkott/packagebuilder). Elementy .editorconfig, RTE, Site Set, przykładowego układu backend example oraz odpowiednie części plików XLIFF i plików mieszanych zachowują MIT, Copyright (c) 2016 Benjamin Kott. Zob. [oryginalny tekst MIT](LICENSES/Sitepackage-Builder-MIT.txt). Autorskie zmiany są objęte GPL-2.0-or-later. Szablon Image.html zawiera odrębne oznaczenie MIT Bootstrap Package.

Przy redystrybucji zachowaj informacje o autorstwie, pochodzeniu, licencjach oraz zmianach. Warunki użycia usług i materiałów zewnętrznych mogą zależeć od ich wersji i sposobu wykorzystania. Licencje polskiberlin nie udzielają praw do cudzych znaków towarowych.

## Informacja licencyjna

Komponenty zewnętrzne i atrybucje - autorska treść dokumentacji jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
