<?php
/**
 * polski.berlin - TYPO3 Extension
 *
 * Author: Dipl.-Inform. Michał Murawicki
 * Rights holder: Roter Ballonchen-Club e.V.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Oprogramowanie powstało w ramach projektu
 * "polski.berlin - Informacyjny portal polonijny
 * dla Polaków w Berlinie (2026)".
 *
 * Utwór powstał w ramach zlecania przez Kancelarię
 * Senatu realizacji zadań w zakresie opieki nad
 * Polonią i Polakami za granicą w 2026 roku.
 *
 * Projekt współfinansowany ze środków Kancelarii
 * Senatu RP za pośrednictwem Fundacji Wolność
 * i Demokracja, w ramach konkursu
 * "Senat - Polonia 2026".
 */

declare(strict_types=1);

use Rbc\Polskiberlin\Backend\CatalogTca as Tca;
use Rbc\Polskiberlin\Backend\PortalScope;

return Tca::parent('place', [
    'street' => Tca::input('Ulica'),
    'house_number' => Tca::input('Numer budynku'),
    'address_extra' => Tca::input('Dopisek do adresu'),
    'postal_code' => Tca::input('Kod pocztowy'),
    'city' => Tca::input('Miejscowość', 255, 'Berlin'),
    'country_code' => Tca::column('Kraj', ['type' => 'country', 'default' => 'DE']),
    'state_region' => Tca::input('Kraj związkowy lub region'),
    'district' => Tca::select('Dzielnica administracyjna', ['' => 'Nie przypisano'] + PortalScope::DISTRICTS),
    'neighborhood' => Tca::input('Osiedle lub część miasta (Ortsteil)'),
    'latitude' => Tca::column('Szerokość geograficzna', [
        'type' => 'input', 'max' => 12, 'nullable' => true, 'default' => null,
    ], 'WGS84, od -90 do 90. Użyj kropki dziesiętnej i maksymalnie 7 miejsc po kropce.'),
    'longitude' => Tca::column('Długość geograficzna', [
        'renderType' => 'polskiberlinPlacePoint',
        'type' => 'input', 'max' => 12, 'nullable' => true, 'default' => null,
    ], 'WGS84, od -180 do 180. Użyj kropki dziesiętnej i maksymalnie 7 miejsc po kropce.'),
    'geo_precision' => Tca::select('Dokładność pinezki', Tca::GEO_PRECISION, 'unknown',
        'Wybierając pozycję przybliżoną, zatwierdzasz ręcznie wybrany, bezpieczny punkt o najwyżej dwóch miejscach po kropce.'),
    'address_visibility' => Tca::select('Widoczność adresu', Tca::ADDRESS_VISIBILITY, 'hidden'),
    'access_note' => Tca::text('Dojazd lub wejście', 'Informacja publiczna przy publicznym adresie.'),
    'social_links' => Tca::inline('Profile społecznościowe', Tca::PLACE_SOCIAL_LINK, 'place'),
    'opening_hours_note' => Tca::text('Godziny otwarcia'),
    'wheelchair_access' => Tca::select('Dostęp dla wózków', [
        'unknown' => 'Nie ustalono', 'yes' => 'Tak', 'partial' => 'Częściowy', 'no' => 'Nie',
    ], 'unknown'),
    'accessibility_note' => Tca::text('Informacje o dostępności'),
    'rental_available' => Tca::select('Możliwość wynajmu', [
        'unknown' => 'Nie ustalono', 'yes' => 'Tak', 'no' => 'Nie',
    ], 'unknown'),
    'rental_info_url' => Tca::externalUrl('Informacje o wynajmie'),
    'polish_connection' => Tca::text('Związek z polską społecznością'),
    'osm_object_type' => Tca::select('Typ obiektu OpenStreetMap', [
        '' => 'Brak', 'node' => 'Punkt', 'way' => 'Linia', 'relation' => 'Relacja',
    ]),
    'osm_object_id' => Tca::input('Identyfikator obiektu OpenStreetMap', 25, '', 'Tylko dla wiarygodnego źródła.'),
], 'name,summary,description,slug'
    . ',--div--;Klasyfikacja,primary_place_type,additional_place_types,topic_categories,audience_categories'
    . ',--div--;Lokalizacja,address_visibility,city,country_code,state_region,district,neighborhood,street,house_number,address_extra,'
    . 'postal_code,access_note,geo_precision,latitude,longitude,osm_object_type,osm_object_id'
    . ',--div--;Kontakt,website_url,public_email,public_phone,social_links'
    . ',--div--;Dodatkowe informacje,opening_hours_note,wheelchair_access,accessibility_note,rental_available,rental_info_url,polish_connection');
