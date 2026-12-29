<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Bezpieczeństwo i prywatność

[Dokumentacja](README.md) | [Konfiguracja](CONFIGURATION.md) | [Utrzymanie](MAINTENANCE.md)

## 1. Zakres

Rozszerzenie stosuje mechanizmy TYPO3 i własne zabezpieczenia dla katalogu, wyszukiwania, zgłoszeń i kont użytkowników. Nie jest samodzielnym systemem zarządzania bezpieczeństwem organizacji ani gwarancją zgodności z RODO. Administrator instalacji odpowiada za konfigurację, polityki, wybór usług i ocenę przetwarzania danych.

## 2. Kontrola dostępu

- Rozdziel dostęp frontendowy i backendowy. Obowiązuje widoczność rekordów oraz zakres aktualnej witryny.
- Uprawnienia zarejestrowanych użytkowników ograniczają operacje prywatne do ich własnego konta i interakcji. Stosuj skonfigurowaną grupę FE.
- Redaktorzy backendu korzystają z wydzielonego drzewa i folderów, w granicach praw TYPO3. Moderacja wymaga dodatkowego uprawnienia; zarządzanie taksonomią i indeksem jest zadaniem administratora.
- Nie udzielaj wszystkim użytkownikom praw administracyjnych. Ustal sposób wycofania dostępu po zakończeniu współpracy i przeglądaj uprawnienia okresowo.

Operacje zmieniające stan wymagają właściwych metod żądań, kontroli sesji i stosownych zabezpieczeń przed niezamierzoną zmianą. Tokeny kont mają ograniczony czas ważności i służą do potwierdzenia określonej operacji. Hasła są obsługiwane przy wykorzystaniu mechanizmów TYPO3 i rozszerzenia sf_register. Nie przechowuj ich w postaci jawnej ani nie wysyłaj w zwykłych wiadomościach.

Wdrażaj HTTPS, poprawną konfigurację trusted hosts, sesji, ciasteczek i e-maila; ogranicz dostęp administracyjny. Utrzymuj TYPO3 i zależności, konfiguruj uprawnienia plików i prywatnych katalogów. Nie umieszczaj sekretów w publicznym katalogu ani w repozytorium.

## 3. Zgłoszenia i konta

| Obszar | Zakres i zasady |
| --- | --- |
| Publiczny katalog | Publikowane dane redakcyjne, kontakty organizacji i miejsca tylko w zatwierdzonym zakresie |
| Zgłoszenia i kontakt | Treść formularza, dane kontaktowe i potwierdzenia niezbędne do obsługi; prywatna kolejka, dostęp dla uprawnionych |
| Konto | Dane rejestracji, stan konta, potwierdzenia oraz dane potrzebne do uwierzytelnienia |
| Interakcje | Prywatne powiązania użytkownika z wpisami; bez publicznych list użytkowników |
| Obsługa techniczna | Dzienniki i ograniczenia nadużyć; zakres i okres przechowywania zależą również od konfiguracji infrastruktury |
| Zdjęcia zgłoszeń | Prywatne do chwili świadomej decyzji o publikacji; dozwolone JPEG, PNG, WebP, do 5 MB |

Zgłoszone zdjęcia są sprawdzane i ponownie kodowane; metadane oryginału nie są potrzebne do publikacji. Nie pozwalaj na wykonywanie przesłanych plików i chroń prywatny storage. Kontrola techniczna nie zastępuje moderacji ani weryfikacji praw do zdjęcia.

Formularze i operacje wrażliwe mają walidację, limity i obsługę błędów. Administrator nie powinien wyłączać zabezpieczeń w celu rozwiązania problemu z formularzem. Informacje diagnostyczne nie powinny ujawniać sekretów ani danych zgłaszających.

## 4. Widoczność geograficzna

W danych miejsca lub lokalizacji wydarzenia rozróżniaj adres publiczny, przybliżony i ukryty. Zmniejszenie dokładności współrzędnych nie oznacza anonimizacji; dla lokalizacji prywatnych sprawdź także tekst wpisu, relacje, nazwę miejsca i notatki. Weryfikuj zarówno HTML, jak i odpowiedź API oraz mapę. Dane dokładne potrzebne redakcji mogą być inne od publicznej prezentacji.

## 5. Retencja i usuwanie

Polecenie `polskiberlin:submissions:retention` realizuje przewidziane operacje retencyjne na danych zgłoszeń i tokenów. Zamknięte zgłoszenia podlegają oczyszczaniu danych po 30 dniach; starsze otwarte zgłoszenia są wskazywane do kontroli, a nie automatycznie rozstrzygane. Regularne uruchamianie polecenia musi być zaplanowane przez administratora. Nie zakładaj, że sam upływ czasu uruchomi zadanie.

Konto można usunąć przez przewidziany proces potwierdzenia; wymaga on usunięcia prywatnych interakcji i obsługi danych powiązanych zgodnie z implementacją. Proces usuwania konta nie zastępuje polityki kopii zapasowych ani obsługi praw osób, których dane dotyczą. Ustal reguły retencji dla logów, poczty, kopii, plików publicznych oraz usług zewnętrznych. Przy odtwarzaniu kopii pilnuj, by nie przywrócić trwale usuniętych danych do bieżącego obiegu.

## 6. Usługi zewnętrzne i obowiązki administratora

Mapa ładuje zewnętrzny styl, kafle i potencjalnie inne zasoby. Przeglądarka może przekazać dostawcy informacje techniczne, takie jak adres IP. Skontroluj aktualne adresy żądań i warunki dostawców, a następnie dostosuj informację o prywatności i konfigurację. Linki do serwisów społecznościowych nie są równoznaczne z osadzaniem ich widgetów; zweryfikuj własny frontend i dodatki.

Uzupełnij politykę prywatności i regulamin konkretnego portalu, dane administratora i kanał realizacji praw osób, zasady publikacji i usuwania, opis transferów i usług oraz wymagane zgody lub inne podstawy. Ocena podstaw przetwarzania, umów z dostawcami i obowiązków informacyjnych zależy od konkretnej instalacji. Wzorcowy kod nie zastępuje analizy prawnej.

## 7. Kontrola wdrożenia

Przed otwarciem portalu sprawdź HTTPS, ograniczenia dostępu, prywatne pliki, uprawnienia ról, potwierdzanie konta, CSRF, limity wysyłania, odzyskiwanie i usuwanie konta, retencję, widoczność geograficzną, kopie i monitorowanie. Testuj z użyciem fikcyjnych danych i osobnych kont.

Rozszerzenie nie stanowi certyfikacji bezpieczeństwa ani zapewnienia zgodności z RODO. Testy offline nie zastępują oceny bezpieczeństwa wdrożenia. Przeglądaj uprawnienia i aktualizacje zależności, regularnie przeprowadzaj testy oraz przekazuj zgłoszenia podatności prywatnym kanałem administratora konkretnej instalacji, bez publikowania danych umożliwiających wykorzystanie problemu.

## Informacja licencyjna

Bezpieczeństwo i prywatność polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
