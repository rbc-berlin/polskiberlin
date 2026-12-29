<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# polskiberlin - rozszerzenie TYPO3 dla portalu lokalnego

**polskiberlin** to rozszerzenie TYPO3 CMS służące do prowadzenia lokalnego portalu informacyjnego: katalogu wydarzeń, organizacji i miejsc, z mapą, wyszukiwarką, kalendarzem oraz obsługą zgłoszeń i kont użytkowników. Powstało na potrzeby polonijnego portalu w Berlinie.

| Parametr | Wartość |
| --- | --- |
| Klucz rozszerzenia | `polskiberlin` |
| Nazwa pakietu Composer | `rbc/polskiberlin` |
| Wersja | [1.0.0](https://github.com/rbc-berlin/polskiberlin/releases/tag/v1.0.0) |
| Typ pakietu | `typo3-cms-extension` |
| TYPO3 | ^14.3 |
| PHP | ^8.2 |
| Zależności | Bootstrap Package ^16.0, ke_search ^7.5, TYPO3 Redirects ^14.3; sf_register ^14.0.4 (wymagany moduł kont) |

Rozszerzenie jest wykorzystywane w portalu [Polski Berlin: wydarzenia, miejsca i organizacje](https://polski.berlin) działającym w środowisku Linux/Composer. Obsługuje instalację TYPO3 w trybie Classic oraz Composer. Dokumentacja dotyczy wersji 1.0.0.

## Funkcje

- Katalogi: wydarzenia z wieloma terminami, organizacje (także firmy), miejsca oraz relacje między nimi.
- Mapa 12 dzielnic Berlina, mapa punktowa MapLibre, kalendarz FullCalendar oraz zintegrowane listy i filtry z indeksem ke_search.
- Konta FE: rejestracja i aktywacja e-mail, logowanie, odzyskiwanie hasła, panel, ulubione i deklaracje udziału.
- Publiczne zgłoszenia i korekty, obsługa zdjęć oraz moderacja w TYPO3 Backend.
- Taksonomia, redakcyjne elementy dzielnicowe, SEO, kontrola widoczności i izolacja danych witryny.

## Szybki start

1. Przygotuj TYPO3 14.3, PHP, obsługiwaną bazę MySQL oraz zależności opisane w [instalacji](Documentation/INSTALLATION.md).
2. Umieść kod rozszerzenia w `typo3conf/ext/polskiberlin` (Classic) lub zainstaluj lokalny pakiet typu `path` (Composer). Włącz rozszerzenie i uaktualnij schemat bazy.
3. Utwórz witrynę o identyfikatorze `polskiberlin`, dodaj Site Set `rbc/polskiberlin`, utwórz strony techniczne i foldery danych oraz wprowadź ich UID w ustawieniach i routingu.
4. Odtwórz taksonomię w module administracyjnym i zbuduj indeks wyszukiwania. Skonfiguruj FAL, pocztę oraz uprawnienia przed udostępnieniem formularzy i kont.

Zobacz [odtworzenie witryny](Documentation/PORTAL_SETUP.md) i [konfigurację](Documentation/CONFIGURATION.md). Kod rozszerzenia: [repozytorium GitHub](https://github.com/rbc-berlin/polskiberlin). Archiwum instalacyjne: [wydanie 1.0.0](https://github.com/rbc-berlin/polskiberlin/releases/tag/v1.0.0). Instalacja nie wymaga rejestracji pakietu w TER ani Packagist. Pakiet zawiera kod, zasoby, taksonomię i dokumentację, nie zaś bazę danych, treści redakcyjne, konta, pliki FAL ani ustawienia konkretnej witryny.

Rozszerzenie można adaptować do innych portali. Jest powiązane z identyfikatorem witryny, polskimi slugami, berlińskimi dzielnicami, strefą Europe/Berlin i identyfikacją projektu. Nie stanowi uniwersalnego katalogu wielowitrynowego; dostosowanie tych elementów może wymagać zmian kodu. Odbiorcę kontaktu i powiadomień redakcyjnych należy skonfigurować. Szczegóły: [konfiguracja](Documentation/CONFIGURATION.md#adaptacja).

## Dokumentacja

- [Indeks dokumentacji](Documentation/README.md)
- [Funkcjonalność](Documentation/FUNCTIONALITY.md), [instrukcja redaktora](Documentation/EDITOR_GUIDE.md), [instrukcja użytkownika](Documentation/USER_GUIDE.md)
- [Architektura](Documentation/ARCHITECTURE.md), [model danych](Documentation/DATA_MODEL.md), [API mapy i wyszukiwania](Documentation/MAP_AND_SEARCH.md)
- [Utrzymanie](Documentation/MAINTENANCE.md), [bezpieczeństwo i prywatność](Documentation/SECURITY_AND_PRIVACY.md), [rozwój](Documentation/DEVELOPMENT.md), [testowanie](Documentation/TESTING.md)
- [Rejestr zmian](CHANGELOG.md)

## Licencje i autorstwo

Autorskie oprogramowanie: GNU GPL 2.0 lub nowsza (SPDX: `GPL-2.0-or-later`). Autor autorskiego oprogramowania: Dipl.-Inform. Michał Murawicki. Podmiot uprawniony do udostępniania rezultatów: Roter Ballonchen-Club e.V.

Publiczna dokumentacja oraz logo i favicon projektu: CC BY 4.0 w zakresie przysługujących praw. Komponenty zewnętrzne zachowują własne licencje i atrybucje. Zobacz [LICENSE](LICENSE), [CC BY 4.0](LICENSES/CC-BY-4.0.txt), [LICENSING.md](LICENSING.md), [COPYRIGHT.md](COPYRIGHT.md) i [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

## Projekt i współfinansowanie

**polski.berlin - Informacyjny portal polonijny dla Polaków w Berlinie (2026)**

Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

- Realizator: Roter Ballonchen-Club e.V.
- Rok realizacji: 2026.
- Oficjalny portal: [Polski Berlin: wydarzenia, miejsca i organizacje](https://polski.berlin).
- Repozytorium GitHub: [rbc-berlin/polskiberlin](https://github.com/rbc-berlin/polskiberlin).
- Wydanie: [v1.0.0](https://github.com/rbc-berlin/polskiberlin/releases/tag/v1.0.0).
- Numer umowy partnerskiej: `1/472/SENAT/2026/BP`.

Atrybucja projektu i informacja o finansowaniu nie udzielają licencji do cudzych znaków ani prawa do sugerowania oficjalnej afiliacji innej instalacji z projektem.

## Informacja licencyjna

polski.berlin - rozszerzenie TYPO3 - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
