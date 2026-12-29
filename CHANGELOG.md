<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Rejestr zmian polskiberlin

[Strona główna](README.md) | [Dokumentacja](Documentation/README.md)

## [1.0.0](https://github.com/rbc-berlin/polskiberlin/releases/tag/v1.0.0) - pierwsze wydanie

Pierwsza wersja rozszerzenia polskiberlin jako oprogramowania open source.

### Funkcjonalności

- Site package TYPO3, strona główna i strony 12 dzielnic; szablony katalogów i detali wpisów.
- Taksonomia, modele miejsca, organizacji, wydarzenia i jego terminów; relacje, adresy i widoczność lokalizacji.
- Wyszukiwanie z ke_search, filtry, sortowanie i paginacja; wspólny stan list, mapy i kalendarza.
- Mapa MapLibre GL JS z podkładem OpenFreeMap, FullCalendar i publiczne API.
- Zgłoszenia nowych wpisów, korekt i kontaktu, moderacja, zdjęcia oraz retencja.
- Konta FE, aktywacja, odzyskiwanie i zarządzanie kontem, prywatne interakcje i widoki użytkownika.
- Ustawienia SEO, konfiguracja routingu, uprawnienia redaktorów i polecenia utrzymaniowe.
- Obsługa niestandardowej lokalizacji i lokalizacji na poziomie terminu, wydarzeń bez godziny końcowej, terminów całodniowych i odnośników zewnętrznych.
- Instalacja w trybie Classic lub Composer oraz dokumentacja konfiguracji i migracji.

### Licencje i dokumentacja

- Oznaczenia kodu GPL-2.0-or-later, dokumentacji CC BY 4.0 i odrębne licencje komponentów zewnętrznych.
- Logo i favicon polski.berlin CC BY 4.0 w zakresie posiadanych praw; znaki towarowe i sugestia oficjalnego powiązania nie są objęte licencją.
- Oznaczenia źródeł zewnętrznych, w tym geometrii dzielnic, oraz informacja o dofinansowaniu projektu.
- Publiczna dokumentacja po polsku: instalacja, konfiguracja, architektura, dane, funkcje, taksonomia, mapa i wyszukiwanie, odtworzenie portalu, instrukcje redaktora/użytkownika, bezpieczeństwo, utrzymanie, rozwój, testy i diagnostyka.

### Instalacja i konfiguracja

- Wymagania: TYPO3 ^14.3, PHP ^8.2, Bootstrap Package ^16.0, ke_search ^7.5, TYPO3 Redirects ^14.3 oraz sf_register ^14.0.4.
- Konfigurowalne UID stron i magazynów, routing oraz odbiorca wiadomości kontaktowych i redakcyjnych.
- Zasoby instalacyjne, skrypt opcjonalnej migracji lokalizacji wydarzeń oraz 11 zestawów testów offline.
- Przewodnik wdrożeniowy: [Instalacja](Documentation/INSTALLATION.md), [Konfiguracja](Documentation/CONFIGURATION.md), [Testowanie](Documentation/TESTING.md).

## Informacja licencyjna

Rejestr zmian rozszerzenia polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
