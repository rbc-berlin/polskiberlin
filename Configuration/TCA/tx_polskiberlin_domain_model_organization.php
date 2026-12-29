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

return Tca::parent('organization', [
    'official_name' => Tca::input('Nazwa oficjalna'),
    'short_name' => Tca::input('Nazwa skrócona'),
    'legal_form' => Tca::select('Forma prawna', Tca::LEGAL_FORMS),
    'legal_form_other' => Tca::input('Inna forma prawna'),
    'registration_number' => Tca::input('Numer rejestrowy', 255, '', 'Numer rejestru organizacji.'),
    'founded_year' => Tca::column('Rok założenia', [
        'type' => 'number', 'format' => 'integer', 'nullable' => true, 'default' => null,
    ]),
    'organization_places' => Tca::inline('Miejsca działalności', Tca::ORGANIZATION_PLACE, 'organization'),
    'activity_districts' => Tca::column('Dzielnice działalności', [
        'type' => 'select', 'renderType' => 'selectCheckBox', 'items' => Tca::items(PortalScope::DISTRICTS),
        'maxitems' => count(PortalScope::DISTRICTS), 'dbFieldLength' => 512,
    ], 'Wybór dzielnicy dodaje organizację do filtra dzielnic. Pinezka wymaga powiązanego miejsca.'),
    'registered_address_line' => Tca::input('Ulica i numer (niepubliczne)'),
    'registered_postal_code' => Tca::input('Kod pocztowy (niepubliczny)'),
    'registered_city' => Tca::input('Miejscowość (niepubliczna)'),
    'registered_country' => Tca::column('Kraj (niepubliczny)', ['type' => 'country']),
    'mission' => Tca::text('Misja'),
    'services' => Tca::text('Oferta i usługi'),
    'service_languages' => Tca::input('Języki kontaktu', 255, '', 'Kody BCP 47 oddzielone przecinkami, np. pl, de, en-GB.'),
    'contact_hours_note' => Tca::text('Godziny kontaktu'),
    'membership_info' => Tca::text('Informacje o członkostwie'),
    'polish_connection' => Tca::text('Związek z polską społecznością'),
    'verified_profile' => Tca::check('Zweryfikowany profil'),
    'social_links' => Tca::inline('Profile społecznościowe', Tca::ORGANIZATION_SOCIAL_LINK, 'organization'),
], 'name,summary,description,slug,official_name,short_name'
    . ',--div--;Klasyfikacja,primary_organization_type,additional_organization_types,topic_categories,audience_categories'
    . ',--div--;Miejsca i dzielnice,activity_districts,organization_places'
    . ',--div--;Kontakt,website_url,public_email,public_phone,social_links,contact_hours_note,service_languages'
    . ',--div--;Rejestracja,legal_form,legal_form_other,registration_number,founded_year,'
    . 'registered_address_line,registered_postal_code,registered_city,registered_country'
    . ',--div--;Dodatkowe informacje,mission,services,membership_info,polish_connection,verified_profile');
