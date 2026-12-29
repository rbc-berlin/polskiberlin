<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Utrzymanie i administracja

[Dokumentacja](README.md) | [Instalacja](INSTALLATION.md) | [Diagnostyka](TROUBLESHOOTING.md)

## 1. Rytm prac

| Częstotliwość przykładowa | Działanie |
| --- | --- |
| Codziennie | Sprawdzenie dostępności, błędów, kolejki moderacji, poczty, retencji i zaległych aktualizacji indeksu |
| Co tydzień | Kontrola danych katalogu, widoczności mapy i kalendarza; kontrola wykonania kopii |
| Co miesiąc | Aktualizacje w środowisku testowym, uprawnienia, stan zależności, rozmiar i rotacja logów |
| Po zmianach | Sprawdzenie routingu, konfiguracji witryny, indeksu, tłumaczeń, formularzy i prywatności |
| Okresowo | Próba odtworzenia kopii, testy regresji, przegląd warunków licencji i usług |

Częstotliwość dostosuj do liczby użytkowników, wymaganego czasu odtworzenia i ryzyka.

## 2. Polecenia CLI

W katalogu projektu Composer użyj:

~~~sh
vendor/bin/typo3 list
vendor/bin/typo3 polskiberlin:search:refresh --status
vendor/bin/typo3 polskiberlin:search:refresh --pending
vendor/bin/typo3 polskiberlin:search:refresh
vendor/bin/typo3 polskiberlin:submissions:retention
~~~

W instalacji Classic uruchamiaj PHP z katalogu głównego instalacji, np.:

~~~sh
php typo3/sysext/core/bin/typo3 list
php typo3/sysext/core/bin/typo3 polskiberlin:search:refresh --status
php typo3/sysext/core/bin/typo3 polskiberlin:submissions:retention
~~~

Najpierw użyj `list` i `help <polecenie>`, aby potwierdzić dostępność i tryb. Status indeksu służy do obserwacji, a pozostałe przebiegi zmieniają stan danych pochodnych lub danych retencyjnych. Retencję uruchamiaj dopiero po uzgodnieniu polityki. Zaplanuj regularne wykonywanie przez mechanizm zadań serwera, ze środowiskiem i użytkownikiem zgodnym z instalacją TYPO3. W szczególności nie uruchamiaj równoległych procesów pełnego uzgodnienia z niekontrolowaną częstotliwością.

Indeks należy okresowo uzgodnić także wówczas, gdy nie wykonywano ostatnio edycji: data przejścia terminu do archiwum może się zmienić bez zapisu rekordu. Nie kasuj globalnie `tx_kesearch_index`, ponieważ może obsługiwać wiele witryn i typów. Po przebudowie porównaj listy, kalendarz i mapę.

Polecenie `polskiberlin:editors:configure` ma domyślny tryb podglądu; `--apply` zapisuje konfigurację. Sprawdź wynik podglądu i lokalne uprawnienia przed zapisem. Nie uruchamiaj go w ciemno na serwerze z istniejącymi grupami. Opcje przygotowania konta i utworzenia redaktora opisuje [konfiguracja](CONFIGURATION.md).

## 3. Kopie i odtwarzanie

Przed aktualizacją, zmianą schematu lub migracją wykonaj spójną kopię bazy, plików FAL, konfiguracji witryny, konfiguracji systemu (z chronionymi sekretami), stanu zależności Composer oraz prywatnych danych potrzebnych do odtworzenia. Nie kopiuj sekretów do publicznego wydania. Kopie przechowuj poza publicznym webrootem, z ograniczonym dostępem i rotacją.

Procedurę odtwarzania przećwicz na środowisku odizolowanym od produkcji i wysyłki poczty. Po odtworzeniu sprawdź zależności, schemat, ustawienia storage i routingu, uprawnienia, cache i indeks. Pamiętaj, że cofnięcie bazy może cofnąć również usunięcia danych i działania moderatorów.

## 4. Aktualizacje i migracje

Przygotuj środowisko testowe z tą samą wersją PHP, TYPO3 i systemem zależności. Przejrzyj changelog dostawców oraz zgodność rozszerzeń. Nie zmieniaj ręcznie tabel TYPO3 na podstawie przykładów modelu danych. Wykorzystaj narzędzia analizy schematu i instalacji TYPO3, sprawdź proponowane zmiany, wykonaj kopię i dopiero potem zastosuj uzgodnione operacje.

W Composer zachowaj kontrolę nad zmianami pliku blokady zależności całej instalacji. Rozszerzenie ma własny manifest, ale nie jest kompletną dystrybucją TYPO3. W Classic zachowaj zgodność katalogów i aktywowanych pakietów. Przy wymianie serwera przenieś lub odtwórz konfigurację Site, FAL, rekordy, taksonomię, rolę użytkowników i ustawienia skrzynki pocztowej; dopasuj UID.

Po aktualizacji wyczyść cache TYPO3 standardowym narzędziem administracyjnym, przebuduj indeks w wymaganym zakresie i wykonaj [testy](TESTING.md). Unikaj ogólnego wyłączania cache, walidacji lub ograniczeń dostępu, ponieważ zaciemnia to przyczynę awarii.

Dla aktualizacji wcześniejszej wersji z lokalizacjami terminów dostępny jest [skrypt migracji](../Configuration/Migrations/migrate-event-locations.sql). Stosuj wyłącznie po dodaniu wymaganych kolumn przez TYPO3, z ręcznie zweryfikowanym PID folderu wydarzeń, wcześniejszym podglądem SELECT, kopią i zgodą administratora. Nie uruchamia się automatycznie przy czystej instalacji.

## 5. Monitoring i wydajność

Obserwuj czas odpowiedzi katalogu, API, rozmiar wyników, obciążenie bazy, opóźnienie indeksowania, błędy SMTP i zadania cykliczne. Mapa ładuje się zależnie od widoku, a wyniki mają paginację i porcjowanie. Nie zwiększaj limitów bez pomiarów i testów obciążenia. Przeglądaj logi infrastruktury oraz TYPO3 bez kopiowania danych osobowych do publicznych zgłoszeń.

Wydajność zależy od konfiguracji i skali danych. Szczególnie oceń rosnący katalog, długie zakresy terminów, awarię usług zewnętrznych i równoległe żądania.

## 6. Redystrybucja i usługi zewnętrzne

Przy udostępnianiu własnych modyfikacji stosuj [licencjonowanie](../LICENSING.md), [prawa](../COPYRIGHT.md) i warunki opisane w [komponentach zewnętrznych](../THIRD_PARTY_NOTICES.md). Zachowaj informacje o autorstwie, finansowaniu, licencjach i atrybucji. Nie rozpowszechniaj danych użytkowników, sekretów ani materiałów, do których nie przysługują odpowiednie prawa.

Monitoruj warunki zewnętrznych usług mapowych, atrybucje i dostępność zasobów. Po zmianie usług, zależności lub konfiguracji wykonaj właściwe próby z [instrukcji testowania](TESTING.md).

## Informacja licencyjna

Utrzymanie polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
