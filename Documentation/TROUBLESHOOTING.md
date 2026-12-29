<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Diagnostyka i rozwiązywanie problemów

[Dokumentacja](README.md) | [Konfiguracja](CONFIGURATION.md) | [Utrzymanie](MAINTENANCE.md)

Przed ingerencją w działający portal zbierz objawy, sprawdź logi, wersje środowiska, zakres witryny i ostatnie zmiany. Odtwórz problem na kopii testowej z fikcyjnymi danymi. Nie umieszczaj w zgłoszeniach sekretów, tokenów, adresów prywatnych ani zrzutów bazy.

| Objaw | Co sprawdzić | Zalecane działanie |
| --- | --- | --- |
| Rozszerzenie niewidoczne | Aktywacja, pakiety, autoload, kompatybilność wersji | Zgodnie z instrukcją instalacji sprawdź listę rozszerzeń i zależności |
| Błąd inicjalizacji kont | Dostępność sf_register i konfiguracja usług | Zainstaluj zgodną zależność oraz sprawdź ustawienia FE |
| Strona bez właściwego układu | Site set, zależność Bootstrap Package, TypoScript | Zweryfikuj aktywny set i szablon strony |
| 404 detalu lub filtra | Slug, limitToPages, UID i site, parametry routingu | Dopasuj konfigurację route enhancer do stron rzeczywistej instalacji |
| Brak wyników | Widoczność, PID, język, kategoria, filtry, indeks | Porównaj rekord źródłowy, status i konfigurację indeksowania |
| Mapa pusta | Dostępność stylu i kafli, zgoda na publikację współrzędnych, błąd JS | Sprawdź konsolę przeglądarki i sieć; nie ujawniaj prywatnego punktu w celu naprawy |
| Błędne terminy | Format czasu, strefa Europe/Berlin, całodniowy koniec, status terminu | Sprawdź zapis i detal; zweryfikuj ustawienia strefy i zmianę czasu |
| Niepełne wyniki mapy/kalendarza | Zakres dat, rodzaj projekcji, porcjowanie | Użyj właściwych filtrów, sprawdź kolejne porcje |
| Formularz nie działa | Walidacja, metoda, sesja, ograniczenia i prywatny storage | Uzupełnij prawidłowe pola i sprawdź logi; nie wyłączaj zabezpieczeń |
| Brak poczty | SMTP, uwierzytelnienie, TLS, adresy i dostępność serwera | Testuj kontrolowanym odbiornikiem; sprawdź konfigurację poczty |
| Konto nieaktywne | Potwierdzenie, termin ważności i grupa FE | Skorzystaj z ponownego wysłania potwierdzenia; sprawdź grupę |
| Brak modułu moderacji | Uprawnienie modułu i folderów danych | Administrator weryfikuje grupę BE, a nie nadaje pełnych praw wszystkim |
| Brak zdjęcia | Uprawnienia i widoczność FAL, stan moderacji, prawa do obrazu | Sprawdź proces zatwierdzenia i docelową referencję |
| Stare dane po edycji | Cache, kolejka i status indeksu | Kontrolowane odświeżenie cache i własnego indeksu |
| Brak informacji w stopce | Szablon i konfiguracja witryny | Sprawdź treść dofinansowania, odnośniki i cache |

## 1. Kolejność diagnostyki indeksu

1. Upewnij się, że działasz w poprawnej witrynie i wskazujesz właściwe foldery.
2. Sprawdź rekord, widoczność, język, typ, powiązania i parametry dat.
3. Uruchom `polskiberlin:search:refresh --status` właściwym CLI.
4. Jeśli są oczekujące zmiany, administrator może użyć `--pending`; pełne uzgodnienie stosuj zgodnie z [procedurą utrzymania](MAINTENANCE.md).
5. Powtórz test listy, detalu i API. Nie kasuj globalnie indeksu.

## 2. Adaptacja do nowej instalacji

Porównaj konfigurację z [odtworzeniem portalu](PORTAL_SETUP.md), zwłaszcza identyfikator witryny, rootPageId, ustawienia folderów, konfigurację stron list i detali oraz UID zapisane przy routingu. Sprawdź domenę i bazowy URL, identyfikatory językowe, konta FE i BE, FAL, SMTP, zasoby oraz aktualne licencje.

Nie nadpisuj konfiguracji Core ani cudzych rozszerzeń. Nie kopiuj przypadkowo istniejącej bazy produkcyjnej do środowiska publicznego. Jeżeli problem występuje dopiero po migracji Classic -> Composer, porównaj autoload, ścieżki konfiguracji i storage oraz wygenerowanie publicznych zasobów przez TYPO3.

## 3. Zgłaszanie problemu

Zapisz wersję rozszerzenia, TYPO3, PHP, wymaganych pakietów, środowisko, ścieżkę widoku (bez sekretów w URL), kroki odtworzenia, oczekiwany wynik i zaobserwowany komunikat. W przypadku problemu bezpieczeństwa korzystaj z prywatnego kanału administratora. Bezpiecznie przechowuj logi i usuń dane osobowe z materiałów przekazywanych poza zespół.

Jeśli problem wymaga migracji bazy, zmiany uprawnień, masowej modyfikacji rekordów albo usunięcia danych, przygotuj kopię i test oraz uzyskaj zgodę osoby odpowiedzialnej za instalację.

## Informacja licencyjna

Diagnostyka polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
