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
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');

const context = {console, setTimeout, clearTimeout, Intl, Date};
context.window = context;
const read = file => fs.readFileSync(path.join(__dirname, '../../Resources/Public', file), 'utf8');
vm.runInNewContext(read('Vendor/fullcalendar-6.1.20/index.global.min.js'), context);
vm.runInNewContext(read('JavaScript/calendar.js').replace('export function', 'function'), context);

const calendar = context.createPortalCalendar({}, {
    initialView: 'dayGridMonth', initialDate: '2027-03-01',
    events: [
        {start: '2027-03-15T23:30:00+01:00', allDay: false},
        {start: '2027-03-01', end: '2027-03-04', allDay: true},
        {start: '2027-03-21', allDay: true, end: null},
        {start: '2027-03-01T18:00:00+01:00', end: '2027-03-03T12:00:00+01:00', allDay: false}
    ]
});
const [late, threeDays, oneDay, timed] = calendar.getEvents();
const ranges = Object.values(calendar.getCurrentData().eventStore.instances).map(instance => instance.range);
assert.equal(late.end, null);
assert.equal(ranges[0].end.toISOString().slice(0, 10), '2027-03-15');
assert.equal(threeDays.endStr, '2027-03-04');
assert.equal(oneDay.end, null);
assert.equal(ranges[2].end.toISOString().slice(0, 10), '2027-03-22');
assert.equal(timed.endStr, '2027-03-03T12:00:00+01:00');
console.log('PASS: 6 kontroli FullCalendar bez renderowania DOM.');
