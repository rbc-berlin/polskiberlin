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
export function createPortalCalendar(element, options) {
    return new FullCalendar.Calendar(element, {
        locale: 'pl', firstDay: 1, timeZone: 'Europe/Berlin',
        // FullCalendar potrzebuje niepustego zakresu do rysowania. Domyślna godzina
        // przesuwałaby znacznik startu o 23:30 również na kolejny dzień.
        defaultTimedEventDuration: {seconds: 1},
        forceEventDuration: false,
        titleRangeSeparator: ' - ',
        buttonText: {today:'Dziś', year:'Rok', month:'Miesiąc', day:'Dzień'},
        height: 'auto', fixedWeekCount: false, showNonCurrentDates: false,
        ...options
    });
}
