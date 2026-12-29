<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Instrukcja redaktora

[Dokumentacja](README.md) | [Taksonomia](TAXONOMY.md) | [Model danych](DATA_MODEL.md)

## 1. Dostęp do backendu

Zaloguj się do TYPO3 na adresie backendu danej instalacji. Pracuj w granicach udostępnionego drzewa stron i folderów danych. Administrator nadaje dostęp redakcyjny, a osobne uprawnienia do moderacji. Nie używaj konta administratora do codziennej redakcji.

W module Web > List wybierz folder danych właściwy dla danego rodzaju wpisu. Edycja stron odbywa się w module Page / Content zależnie od konfiguracji TYPO3. Nazwy modułów i zakładek mogą być przetłumaczone przez ustawienia języka backendu.

## 2. Miejsca

1. Utwórz rekord miejsca w odpowiednim folderze.
2. Wpisz nazwę i opis. Wybierz typ główny, pozostałe kategorie stosownie do rzeczywistej działalności, dzielnicę i dane dostępności.
3. Uzupełnij adres, jeśli może być ujawniony. Określ widoczność adresu i dokładność geograficzną; punkt wybierz na mapie, jeśli jest znany i można go publikować.
4. Dodaj linki, kontakt oraz obraz, jeśli masz prawo do publikacji.
5. Zapisz rekord jako ukryty, sprawdź dane i następnie opublikuj. Zweryfikuj stronę szczegółową i listę jako niezalogowany odwiedzający.

Nie publikuj adresów prywatnych bez podstawy. Widoczność przybliżona nie oznacza zgody na ujawnienie dokładnej ulicy, numeru ani kodu pocztowego. Opis i nazwa również mogą ujawniać lokalizację, więc sprawdź je niezależnie od ustawień technicznych.

## 3. Organizacje

Utwórz rekord organizacji, podaj nazwę, opis, typ główny i tematy, obszar działania i dostępne dane kontaktowe. Powiąż miejsca z organizacją przez relacje i określ ich rolę (np. siedziba, filia, punkt usług). Jedno miejsce może służyć różnym organizacjom.

Dodaj tylko działające odnośniki do oficjalnych stron i profili. Ustaw poprawne etykiety, jeżeli platforma jest nietypowa. Zweryfikuj, jaka lokalizacja wyświetli się w katalogu i na mapie. Brak stałej siedziby nie wymaga wymyślania adresu.

## 4. Wydarzenia i terminy

1. Utwórz wydarzenie z tytułem, opisem i głównym typem wydarzenia. Uzupełnij tematy, odbiorców, format (stacjonarne, online, hybrydowe), cenę i dostępność adekwatnie do informacji organizatora.
2. Opcjonalnie powiąż organizatora i miejsce z katalogu. Dla lokalizacji spoza katalogu użyj danych niestandardowych. W przypadku nieujawnionego lub nieustalonego miejsca zastosuj odpowiedni status i widoczność.
3. Dodaj co najmniej jeden właściwy termin. Początek jest wymagany, koniec opcjonalny. Dla wydarzenia całodniowego zaznacz odpowiednią opcję; dla wielodniowego podaj ostatni dzień, jeśli jest znany.
4. W razie różnych lokalizacji ustaw miejsce na poziomie terminu, zamiast zmieniać miejsce wszystkich terminów. Termin może dziedziczyć dane wydarzenia.
5. Wybierz status terminu odpowiedni do sytuacji. Odwołanie lub przełożenie wydarzenia nie oznacza skasowania historii.
6. Zapisz i sprawdź szczegóły, listę wydarzeń, kalendarz i mapę. Kontroluj strefę Europe/Berlin, zwłaszcza w dniu zmiany czasu.

Nie wpisuj sztucznej godziny 00:00 dla wydarzenia, którego godzina nie ma znaczenia. Nie deklaruj darmowego wstępu ani dostępności bez informacji od organizatora. Przy nieznanej cenie stosuj wartość nieznaną.

## 5. Strony i artykuły

Treści redakcyjne można tworzyć za pomocą typowych stron i elementów treści TYPO3. Dbaj o nagłówki, tekst alternatywny obrazów, opisy odnośników, SEO i poprawne menu. Strona w gałęzi dzielnicy może automatycznie dziedziczyć jej kod; w ustawieniach strony można wskazać dzielnicę ręcznie lub wyłączyć przypisanie. Przypisuj tematy przez dostępną taksonomię, a nie przez tworzenie duplikatów kategorii.

Przy publikacji weryfikuj publiczny podgląd, również na małym ekranie. Po zmianie adresu strony lub sluga sprawdź poprawność przekierowań i odnośników.

## 6. Moderacja zgłoszeń

Moduł zgłoszeń jest dostępny dla użytkowników backendu z odpowiednim uprawnieniem oraz dostępem do folderu zgłoszeń i folderów docelowych.

- Nowe zgłoszenie przyjmij do rozpatrzenia. Sprawdź treść, kompletność, duplikaty, wiarygodność, kategorię i prawo do publikacji.
- Przy nowym wpisie można utworzyć ukryty szkic, uzupełnić go i przygotować do decyzji. Przy korekcie sprawdź wskazany aktualny rekord.
- Akceptacja i odrzucenie są decyzjami kończącymi obsługę zgłoszenia. Zapisz uzasadnienie redakcyjne bez zbędnych danych osobowych.
- Uzupełnij wymagane pola szkicu, a następnie sprawdź jego widoczność; akceptacja zgłoszenia nie zastępuje zwykłej kontroli redakcyjnej publikacji.
- Zdjęcie zgłoszone przez użytkownika nie jest publiczne automatycznie. Skorzystaj z opcji publikacji zdjęcia wyłącznie po potwierdzeniu praw i ocenie treści.

Zgłoszenia są obsługiwane w kolejce z retencją danych. Nie przekazuj danych kontaktowych zgłaszających osobom trzecim, nie kopiuj ich do publicznego opisu i nie eksportuj kolejki do niezabezpieczonych plików. Zgłoszenie kontaktowe nie jest samo w sobie wpisem katalogowym.

## 7. Kontrola jakości przed publikacją

- Rekord ma właściwy typ i sensowny opis, bez danych nieprzeznaczonych do publikacji.
- Data, termin, status, miejsce, widoczność i współrzędne są zgodne.
- Relacje i linki prowadzą do właściwych miejsc i organizacji.
- Obrazy mają podstawę wykorzystania i tekst alternatywny.
- Zgłoszenie, źródło i notatki redaktora pozostają w przeznaczonych do tego polach.
- Strona działa po zapisaniu i odświeżeniu indeksu. W razie rozbieżności zgłoś administratorowi, zamiast usuwać dane indeksu.

W przypadku niespodziewanego działania skorzystaj z [diagnostyki](TROUBLESHOOTING.md).

## Informacja licencyjna

Instrukcja redaktora polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
