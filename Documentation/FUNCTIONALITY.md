<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Funkcjonalność

[Indeks](README.md) | [Redakcja](EDITOR_GUIDE.md) | [Użytkownik](USER_GUIDE.md)

Opis obejmuje funkcje implementacji projektu 2026, nie plan rozwoju. Dostępność w konkretnej instalacji zależy od konfiguracji witryny, uprawnień, danych, FAL i usług.

## Katalog wydarzeń

- Publiczna lista i szczegół, wyszukiwanie tekstowe, filtry kategorii/dzielnicy/formatu i zakres nadchodzący/archiwalny.
- Jeden Event może mieć wiele EventOccurrence, z oddzielnymi datami, statusem i lokalizacją. Format stacjonarny, zdalny i hybrydowy jest wspólny dla cyklu.
- Zgłoszona lokalizacja może być istniejącym Place lub niestandardowym adresem niezależnie od katalogu; termin dziedziczy bądź nadpisuje lokalizację. Lokalizacja może pozostawać nieustalona lub nieujawniona.
- Koniec terminu nie jest obowiązkowy; wydarzenie może trwać cały dzień, obejmować zakres dni lub mieć wyłącznie godzinę początku. Kalendarz poprawnie uwzględnia Europe/Berlin.
- Przełożone wydarzenia mogą zachować publiczny szczegół bez terminu; odwołane i ukryte nie są zwykłymi aktywnymi wynikami.
- Organizatorzy, cena, dostępność, wiek, język, program, linki do wydarzenia i uczestnictwa online; zdjęcia i galeria, o ile opublikowano odpowiednie dane.

## Katalog organizacji i miejsc

Profile obejmują organizacje, instytucje, firmy i inicjatywy, powiązane miejsca i obszary działalności. Miejsce może istnieć niezależnie od organizacji i mieć wiele relacji. Dane kontaktowe, publiczne kanały społecznościowe i ich linki są redagowane, a odnośniki zewnętrzne otwierane z ustawieniami ochronnymi. Własna logika obsługuje adresy ukryte, dokładne i przybliżone: brak publicznej pinezki nie oznacza braku profilu. Wyszukiwarki filtrują typy, tematy, dzielnice i dostępność; strony szczegółów prezentują publiczne zdjęcia i relacje. Znaki społeczne poza TikTok są ładowane z Bootstrap Package; TikTok ma tekstową etykietę.

## Wyszukiwarka, mapa i kalendarz

| Widok | Działanie |
| --- | --- |
| / | mapa konturowa 12 dzielnic, nawigacja do sekcji |
| /dzielnica/{kod} | treści redakcyjne, statystyki i listy dzielnicy, jeśli dodano odpowiednie pluginy |
| /szukaj | wspólne wyniki Event, Organization, Place i publicznych stron redakcyjnych; lista, mapa, kalendarz kompaktowy |
| /mapa | widok katalogowy punktów i klastrów, filtrowanie obszaru |
| /kalendarz | terminy wydarzeń, widoki miesiąc/dzień/rok |
| listy tematyczne | katalog pojedynczego rodzaju z właściwymi filtrami, sortowaniem i paginacją |

Wybór kategorii i czasu jest stosowany na serwerze. Wyszukiwanie tekstowe opiera się na ke_search oraz weryfikacji aktualnego katalogu; publiczne strony TYPO3 mogą być indeksowane. Kalendarz liczy terminy, lista rekordy; mapa pokazuje współrzędne, nie prywatne położenia. [Szczegóły API](MAP_AND_SEARCH.md).

## Zgłoszenia i kontakt

Użytkownik wybiera nowy wpis lub korektę istniejącego wydarzenia, organizacji bądź miejsca w /dodaj. Wysyłka nie publikuje automatycznie danych. Formularz może wymagać zalogowania, jeśli administrator włączy odpowiednią opcję; domyślnie jest publiczny. Można dołączyć pojedynczy obraz JPEG/PNG/WebP do 5 MB po potwierdzeniu praw. Zgłoszenie trafia do kolejki, moderator podejmuje je, sporządza szkic lub stosuje poprawki, przyjmuje albo odrzuca z notatką. Obrazy w prywatnym FAL nie stają się publiczne przed zatwierdzeniem. /kontakt obsługuje wiadomości i zgłoszenie błędu z linkiem do wpisu. Wysyłka SMTP wymaga poprawnej konfiguracji. [Redakcja](EDITOR_GUIDE.md).

## Konto FE

- Rejestracja i aktywacja przez jednorazowy link e-mail; możliwość ponowienia wiadomości. Uwierzytelnienie zapewnia TYPO3, stan konta rozróżnia nieaktywność i administracyjną blokadę.
- Logowanie, wylogowanie, opcjonalna sesja do 30 dni, odzyskanie i zmiana hasła, opcjonalne dane imienia i nazwiska, zmiana e-maila z potwierdzeniem, potwierdzane usunięcie konta.
- Własne polubienia wydarzeń, deklaracje „Wezmę udział” niezależne od polubienia, ulubione organizacje i miejsca. Panel zawiera przegląd, wydarzenia (w tym prywatny kalendarz zapisanych deklaracji), organizacje i miejsca (także mapa publicznych pozycji) oraz ustawienia. Wpis niedostępny można usunąć z własnych zapisów.
- Szczegóły pokazują zagregowane liczniki; nie udostępniają list innych uczestników ani ich profili. Deklaracja nie jest rezerwacją lub biletem.

## Funkcje administracyjne

Taksonomia i kod dzielnicy, samodzielny moduł zarządzania indeksem, aktualizacje przyrostowe, retencja zgłoszeń i tokenów, zawężone role FE/BE, standardowe elementy treści TYPO3, polskie metadane, canonical, robots, sitemap XML i przekierowania slugów. Wymagana konfiguracja [utrzymania](MAINTENANCE.md).

## Poza zakresem

Nie ma samoobsługowego zarządzania publicznym profilem organizacji przez podmiot zewnętrzny, sprzedaży biletów, rezerwacji, płatności, automatycznego importu cudzych baz/wydarzeń, automatycznej publikacji propozycji, komunikatora ani publicznej listy uczestników. Pakiet nie obejmuje treści katalogu oficjalnego portalu. Obsługa innych miast i pełnej wielojęzyczności wymaga adaptacji kodu.

## Informacja licencyjna

Funkcjonalność polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
