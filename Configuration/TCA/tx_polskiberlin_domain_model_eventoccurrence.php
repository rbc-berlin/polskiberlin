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
use Rbc\Polskiberlin\Backend\EventDatetimeElement;
use Rbc\Polskiberlin\Backend\EventValidation;

$date = [
    'type' => 'datetime', 'format' => 'datetimesec', 'renderType' => 'polskiberlinEventDatetime',
    'nullable' => true, 'default' => null, 'size' => 28,
];
$help = 'Czas lokalny w Berlinie. W dniu jesiennej zmiany czasu formularz pokaże wybór wystąpienia powtarzającej się godziny.';
$tca = Tca::child('Termin wydarzenia', 'starts_at', 'event', [
    'is_all_day' => Tca::check('Całodniowy', false),
    'starts_at' => Tca::column('Początek', ['required' => true] + $date, $help),
    'ends_at' => Tca::column('Koniec (opcjonalnie)', $date, 'Pozostaw datę pustą lub ją wyczyść, gdy koniec jest nieznany. ' . $help),
    ...Tca::eventLocation(true),
    'online_url_override' => Tca::externalUrl('Inny link do udziału online w tym terminie'),
    'occurrence_note' => Tca::text('Uwagi do terminu'),
    'occurrence_status' => Tca::select('Status terminu', EventValidation::STATUSES, 'scheduled',
        'Aby wznowić termin, wybierz „Zaplanowane” i wyłącz „Ukryty termin”. Pozostałe terminy zachowują swoje statusy.'),
    'hidden' => Tca::check('Ukryty termin'),
]);
$tca['columns']['is_all_day']['description'] = 'Wybierz ostatni dzień włącznie. Dla jednego dnia możesz pozostawić koniec pusty.';
$tca['ctrl']['label_userFunc'] = EventDatetimeElement::class . '->label';
$tca['ctrl']['delete'] = 'deleted';
$tca['ctrl']['enablecolumns'] = ['disabled' => 'hidden'];

return $tca;
