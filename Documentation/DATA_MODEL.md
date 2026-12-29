<!--
SPDX-License-Identifier: CC-BY-4.0
Autorzy dokumentacji: Zespół polski.berlin
Podmiot uprawniony: Roter Ballonchen-Club e.V.
-->
# Model danych

[Indeks](README.md) | [Architektura](ARCHITECTURE.md) | [Instrukcja redaktora](EDITOR_GUIDE.md)

## 1. Źródła schematu

Rzeczywisty schemat TYPO3 powstaje łącznie z TCA, `ext_tables.sql` oraz schematów zależności. Nie należy traktować samego pliku SQL (często zawiera wyłącznie uzupełnienia typów i indeksów) jako kompletnego skryptu CREATE TABLE dla pustej bazy. Pole systemowe `uid` identyfikuje rekord, `pid` magazyn; TYPO3 obsługuje daty, usuwanie logiczne i enablecolumns zgodnie z definicją tabeli. Dane publiczne odnoszą się do Live i witryny polskiberlin. Relacje używają UID z bieżącej instalacji, a nie globalnego identyfikatora projektu.

~~~mermaid
erDiagram
    EVENT ||--o{ EVENT_OCCURRENCE : terms
    EVENT }o--o{ ORGANIZATION : organizers
    PLACE |o--o{ EVENT : default_place
    PLACE |o--o{ EVENT_OCCURRENCE : place_override
    ORGANIZATION ||--o{ ORGANIZATION_PLACE : relations
    PLACE ||--o{ ORGANIZATION_PLACE : venues
    ORGANIZATION ||--o{ ORGANIZATION_SOCIAL_LINK : links
    PLACE ||--o{ PLACE_SOCIAL_LINK : links
    FE_USER ||--o{ EVENT_INTERACTION : saves
    EVENT ||--o{ EVENT_INTERACTION : target
    FE_USER ||--o{ ORGANIZATION_FAVORITE : saves
    ORGANIZATION ||--o{ ORGANIZATION_FAVORITE : target
    FE_USER ||--o{ PLACE_FAVORITE : saves
    PLACE ||--o{ PLACE_FAVORITE : target
    FE_USER |o--o{ CONTENT_SUBMISSION : submits
    FE_USER ||--o{ ACCOUNT_TOKEN : confirms
~~~

Diagram przedstawia logiczne powiązania, a nie fizyczne klucze obce SQL. Kategorie i referencje plików TYPO3 nie zostały powtórzone przy każdej encji.

## 2. Katalog

Modele domenowe w `Classes/Domain/Model`. `CatalogRecord` jest wspólną abstrakcją, bez osobnej tabeli: name/title, slug, summary, description, main_image, gallery, topic_categories, audience_categories, search_aliases, is_featured, origin_kind, last_verified_at. Event używa tytułu `title`, Place/Organization nazwy `name`. TCA zapewnia FAL (sys_file_reference), kategorie sys_category i standardowe pola widoczności. Publiczność rekordu jest sprawdzana w kontekście czasu, hidden, starttime, endtime, magazynu, powiązań i Live. W katalogu ukryty szkic nie jest wynikiem publicznym. Slug jest rozstrzygany w obrębie właściwego rodzaju, PID i języka, kontrolowany przez warstwę zapisów; zmiany mogą tworzyć przekierowania.

### Event i EventOccurrence

| Model | Tabela |
| --- | --- |
| Event | `tx_polskiberlin_domain_model_event` |
| EventOccurrence | `tx_polskiberlin_domain_model_eventoccurrence` |
| relacja Event - Organization (MM) | `tx_polskiberlin_event_organizer_mm` |

Event zawiera treść wspólną dla cyklu, np. tytuł, opis, typ (event_type), format (onsite/online/hybrid), location_status (known/tba/undisclosed), organizatorów z katalogu i unlisted_organizer_name, domyślną lokalizację, online_url, external_url i jego etykietę. Cena: price_policy (unknown/free/paid/donation), opcjonalne price_amount i price_currency (ISO 4217, EUR domyślnie), price_note. Dalsze dane: event_languages, age_min/max, contributors_note, program_note, accessibility_note, participation_note. Zakres wieku 0-120, minimum nie większe od maksimum; kwota nieujemna, do dwóch miejsc dziesiętnych, tylko dla paid. Format i status lokalizacji obowiązują wszystkie terminy.

Occurrence to dziecko IRRE (event, sorting), starts_at, opcjonalne ends_at, is_all_day, occurrence_status, hidden, miejsce i link online nadpisujący domyślne, occurrence_note. Początek wymagany dla terminu, znany koniec późniejszy od początku. Zapis znaczników czasu w UTC (BIGINT), prezentacja i wybór w Europe/Berlin. Implementację wspierają `BerlinDatetimeFields`, `EventDatetimeElement` i `EventTime`. Przy jesiennej zmianie czasu trzeba wskazać wystąpienie powtórzonej godziny; nieistniejąca godzina wiosenna jest odrzucana.

| Przykład fikcyjny | Początek | Koniec |
| --- | --- | --- |
| Spotkanie 10 lutego, koniec znany | 10.02 17:00 | 10.02 19:00 |
| Spotkanie 10 lutego, koniec nieznany | 10.02 17:00 | NULL; filtr do następnej północy |
| Całodniowe 10 lutego | 10.02 00:00 | opcjonalny; granica filtrowania następna północ |
| Całodniowe 10-12 lutego | 10.02 00:00 | użytkownik wybiera 12.02 włącznie; w bazie 13.02 00:00 |

Brak końca nie oznacza fikcyjnej godziny zakończenia i nie jest uzupełniany w DB; granica wyłączna w filtrach potrzebna jest do porównania zakresów i projekcji. Wydarzenia zakończone obsługuje archiwum. Cancellation_status i occurrence_status: scheduled, cancelled, postponed. Odwołanie ukrywa rekord; przełożone wydarzenie może zachować publiczny szczegół z komunikatem bez aktywnego terminu. Nowy zaplanowany termin przywraca przełożone wydarzenie. Zwykła publikacja zaplanowanego Event wymaga co najmniej jednego widocznego poprawnego terminu. `EventValidation` kontroluje zależności czasu, formatu, lokalizacji i statusu.

### Lokalizacja Event / Occurrence

Oba modele mają współdzielone pola/trait `CustomEventLocation`. W Event location_mode ma wartości catalog lub custom, a w Occurrence dodatkowo inherit.

| Tryb | Źródło lokalizacji |
| --- | --- |
| Event: catalog | default_place wskazuje publiczny Place |
| Event: custom | pola lokalizacji bez konieczności tworzenia Place |
| Occurrence: inherit | dziedziczy lokalizację Event |
| Occurrence: catalog | place_override wskazuje inny Place; nie uzupełnia braków z domyślnego |
| Occurrence: custom | własne pola terminu zastępują lokalizację wydarzenia |

Pola custom w obu tabelach: location_mode, location_name, street, house_number, postal_code, city, country_code, district, latitude, longitude, address_visibility, geo_precision, access_note. Współrzędne DECIMAL(10,7), domyślnie NULL. Wymaga się wskazania miejsca albo wystarczających danych niestandardowych przy znanej lokalizacji i stacjonarnym/hybrydowym aktywnym terminie. Nie ma automatycznego tworzenia Place.

### Organization

Tabela `tx_polskiberlin_domain_model_organization`. Poza wspólnymi polami: official_name, short_name, primary_organization_type, additional_organization_types, legal_form (opcjonalna legal_form_other), registration_number, founded_year, public_email, public_phone, website_url, social_links, organization_places, activity_districts, adres rejestrowy, mission, services, service_languages, contact_hours_note, membership_info, polish_connection, verified_profile. Kontakt ma być publicznie przeznaczony do publikacji. Adres rejestrowy nie jest automatycznie pinezką. Publiczne miejsca działalności zależą od relacji i widoczności Place; dzielnice działalności mogą zostać określone redakcyjnie. Organizacją może być firma. Nie twórz drugiej encji dla jej siedziby poza relacją OrganizationPlace.

### Place

Tabela `tx_polskiberlin_domain_model_place`. primary_place_type i additional_place_types, street, house_number, address_extra, postal_code, city, country_code, state_region, district, neighborhood, latitude, longitude, address_visibility, geo_precision, access_note; website_url, public_email, public_phone, social_links, opening_hours_note, wheelchair_access, accessibility_note, rental_available, rental_info_url, polish_connection i opcjonalne identyfikatory OSM. Widoczność, nie sama obecność współrzędnych, wpływa na wyświetlanie.

| Pola | Reguła projekcji publicznej (PlaceLocation::fromEditorialData) |
| --- | --- |
| address_visibility = public | można pokazać dopuszczone składniki adresu i zatwierdzone współrzędne |
| approximate | wyłącznie ogólne dane city/countryCode/stateRegion, ewentualnie dzielnica i zatwierdzony punkt przybliżony |
| hidden | brak publicznych danych lokalizacji i punktu |
| geo_precision = unknown/hidden | brak punktu |
| geo_precision = approximate | najwyżej dwa miejsca po przecinku w zatwierdzonej parze WGS84 |
| geo_precision = exact | pełna poprawna para WGS84 tylko przy publicznej widoczności |

Weryfikacja szerokości -90..90 i długości -180..180, maks. siedem miejsc po przecinku dla dokładnego punktu. Nie mieszaj pozycji z różnych źródeł. Rekord bez punktu może być publicznym wynikiem listowym. Model `EventLocation` nie ujawnia nazwy ukrytego miejsca; przybliżona lokalizacja nie udostępnia prywatnych wskazówek. Zobacz [prywatność](SECURITY_AND_PRIVACY.md).

### Relacje i SocialLink

| Model | Tabela | Pola |
| --- | --- | --- |
| OrganizationPlace | `tx_polskiberlin_domain_model_organizationplace` | organization, place, relation_role, is_primary, note, sorting |
| OrganizationSocialLink | `tx_polskiberlin_domain_model_organizationsociallink` | organization, platform, url, label, sorting |
| PlaceSocialLink | `tx_polskiberlin_domain_model_placesociallink` | place, platform, url, label, sorting |

OrganizationPlace umożliwia wiele miejsc i wiele organizacji przy jednym miejscu; wyjątkowość pary z rolą. Role: headquarters, branch, operator, service_point, activity_venue, other. Dzieci nie stanowią osobnych publicznych katalogów. SocialLink nie jest pojedynczą tabelą wspólną: link należy do dokładnie jednego typu rodzica i jest sprawdzany przed publikacją. Obsługiwane są HTTP(S), a kontakt e-mail/telefon jest prezentowany oddzielnie. Brak uprawnienia do cudzych znaków nie wpływa na poprawność odnośnika.

## 3. Zgłoszenia

`ContentSubmission` jest definicją domeny kolejki, nie pełnym modelem persystencji Extbase. Tabela `tx_polskiberlin_domain_model_contentsubmission`: submission_type (event/organization/place), action (create/correction), target_uid, payload, contact_name/email, submitted_by_fe_user, status (new/in_review/accepted/rejected), reviewed_by_be_user/at, review_note, draft_uid, resolved_record_uid, attachment_references, request_key, purged_at. Użytkownik może zgłosić nowy wpis lub korektę; korekta odnosi się do istniejącego rekordu. Dane są niepubliczne i moderowane. Zgłoszenie nie jest wpisem katalogowym; zaakceptowany nowy wpis wymaga opublikowania powiązanego szkicu. Obraz w prywatnym FAL może zostać skopiowany do publicznego storage dopiero w zatwierdzonym przebiegu.

## 4. Konta, interakcje i indeks

| Tabela | Przeznaczenie / klucze |
| --- | --- |
| `fe_users` | konto TYPO3; dodatkowe pole tx_polskiberlin_email o unikalności; pola aktywacji zapewniane przez sf_register |
| `tx_polskiberlin_domain_model_usereventinteraction` | fe_user, event, pid; niezależne is_liked i is_attending; klucz główny (fe_user,event) |
| `tx_polskiberlin_domain_model_userorganizationfavorite` | klucz (fe_user,organization) |
| `tx_polskiberlin_domain_model_userplacefavorite` | klucz (fe_user,place) |
| `tx_polskiberlin_accounttoken` | fe_user, purpose, digest, expires, pending_email; jednorazowe akcje aktywacji, resetu, zmiany adresu i usunięcia |
| `tx_polskiberlin_session` | oddzielny magazyn sesji FE portalu |
| `tx_kesearch_index` | tabela zewnętrzna ke_search, cztery własne typy i PID portalu |
| `sys_category` | tx_polskiberlin_key, unikalny klucz słownika |
| `pages` | tx_polskiberlin_district_code, tx_polskiberlin_district_assignment, tx_polskiberlin_search_topics |

Stan konta uwzględnia m.in. aktywację i blokadę administracyjną. Prywatne interakcje są przypisane do aktywnego właściciela, nie do publicznego profilu; sumy to agregaty aktywnych kont. Usunięcie konta usuwa jego relacje i unieważnia sesje/tokeny; nie usuwa publicznych treści katalogu. Zgłoszenia są odłączane od konta zgodnie z regułami retencji. Szczegóły [bezpieczeństwa](SECURITY_AND_PRIVACY.md).

Indeks przechowuje pochodne dokumenty tekstowe, nie dane źródłowe. Odtworzenie indeksu nie wymaga importowania starej tabeli. Własne dane programu i relacje różnią się od odtwarzalnych cache i indeksu. Zmiany istniejącej bazy wymagają odrębnej kontroli migracji.

## Informacja licencyjna

Model danych polskiberlin - dokumentacja jest dostępna na licencji Creative Commons Uznanie autorstwa 4.0 Międzynarodowa.

Pewne prawa zastrzeżone na rzecz Zespołu polski.berlin oraz Roter Ballonchen-Club e.V.

Utwór powstał w ramach zlecania przez Kancelarię Senatu realizacji zadań w zakresie opieki nad Polonią i Polakami za granicą w 2026 roku. Projekt współfinansowany ze środków Kancelarii Senatu RP za pośrednictwem Fundacji Wolność i Demokracja, w ramach konkursu Senat - Polonia 2026.

Zezwala się na dowolne wykorzystanie utworu, pod warunkiem zachowania ww. informacji, w tym informacji o stosowanej licencji, o posiadaczach praw oraz o zleceniu zadania publicznego przez Kancelarię Senatu oraz przyznaniu dotacji na jego wykonanie w 2026 roku. Zastosowanie zgodnie z warunkami CC BY 4.0, w tym wskazaniem zmian. Fragmenty kodu zachowują właściwe licencje.

[Tekst prawny - Uznanie autorstwa 4.0 Międzynarodowa - Creative Commons](https://creativecommons.org/licenses/by/4.0/legalcode.pl)
