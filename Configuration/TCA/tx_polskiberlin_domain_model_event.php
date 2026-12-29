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
use Rbc\Polskiberlin\Backend\EventValidation;

$organizers = Tca::foreign('Organizatorzy z katalogu', Tca::ORGANIZATION);
$organizers['config']['renderType'] = 'selectMultipleSideBySide';
$organizers['config']['items'] = [];
$organizers['config']['MM'] = Tca::EVENT_ORGANIZERS;
$organizers['config']['maxitems'] = 9999;
$organizers['config']['multiple'] = false;

$location = Tca::eventLocation(false);
return Tca::parent('event', [
    'format' => Tca::select('Format wydarzenia', EventValidation::FORMATS, '',
        'Format obowiązuje wszystkie terminy. Hybrydowy umożliwia udział na miejscu i online w tym samym terminie.'),
    'location_status' => Tca::select('Status lokalizacji', EventValidation::LOCATION_STATUSES, '',
        'Wspólny dla wszystkich terminów. Gdy status to „Znana”, każdy termin stacjonarny lub hybrydowy potrzebuje miejsca.'),
    'occurrences' => Tca::inline('Terminy wydarzenia', Tca::EVENT_OCCURRENCE, 'event'),
    'organizers' => $organizers,
    'unlisted_organizer_name' => Tca::input('Organizatorzy spoza katalogu'),
    ...$location,
    'online_url' => Tca::externalUrl('Domyślny link do udziału online'),
    'external_url' => Tca::externalUrl('Oficjalna strona wydarzenia'),
    'external_link_label' => Tca::input('Etykieta oficjalnego linku'),
    'price_policy' => Tca::select('Odpłatność', EventValidation::PRICES, 'unknown'),
    'price_amount' => Tca::column('Najniższa cena', ['type' => 'number', 'format' => 'decimal', 'nullable' => true, 'default' => null],
        'Pole opcjonalne, tylko gdy wydarzenie jest płatne.'),
    'price_currency' => Tca::input('Waluta (ISO 4217)', 3, 'EUR'),
    'price_note' => Tca::text('Informacje o cenie, wpłatach i zniżkach'),
    'contributors_note' => Tca::text('Prowadzący i artyści'),
    'program_note' => Tca::column('Program', [
        'type' => 'text', 'enableRichtext' => true, 'richtextConfiguration' => 'polskiberlin',
    ]),
    'event_languages' => Tca::input('Języki wydarzenia', 255, '', 'Kody BCP 47 oddzielone przecinkami, np. pl, de, en-GB.'),
    'age_min' => Tca::column('Minimalny wiek', ['type' => 'number', 'format' => 'integer', 'nullable' => true, 'default' => null]),
    'age_max' => Tca::column('Maksymalny wiek', ['type' => 'number', 'format' => 'integer', 'nullable' => true, 'default' => null]),
    'accessibility_note' => Tca::text('Dostępność'),
    'participation_note' => Tca::text('Warunki uczestnictwa'),
    'cancellation_status' => Tca::select('Status wydarzenia', EventValidation::STATUSES, 'scheduled',
        'Odwołanie ukrywa wydarzenie. Aktywny termin przywraca przełożone wydarzenie do statusu „Zaplanowane”. Odwołane wydarzenie można odsłonić po zmianie statusu i sprawdzeniu terminów.'),
    'status_note' => Tca::text('Komunikat o odwołaniu lub przełożeniu'),
], 'title,summary,description,slug'
    . ',--div--;Klasyfikacja,event_type,topic_categories,audience_categories'
    . ',--div--;Terminy i lokalizacja,format,location_status,' . implode(',', array_keys($location)) . ',online_url,occurrences'
    . ',--div--;Organizatorzy i linki,organizers,unlisted_organizer_name,external_url,external_link_label'
    . ',--div--;Cena i uczestnictwo,price_policy,price_amount,price_currency,price_note,age_min,age_max,participation_note,accessibility_note'
    . ',--div--;Program,program_note,contributors_note,event_languages'
    . ',--div--;Status wydarzenia,cancellation_status,status_note');
