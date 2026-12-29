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
import { DateTime } from 'luxon';
import FormEngine from '@typo3/backend/form-engine.js';

const zone = 'Europe/Berlin';

class BerlinDatetime extends HTMLElement {
    connectedCallback() {
        const form = this.closest('form');
        if (!form) {
            return;
        }

        const date = this.querySelector('[data-pb-date] input[data-input-type="datetimepicker"]');
        const time = this.querySelector('[data-pb-time] input[data-input-type="datetimepicker"]');
        const timeSection = this.querySelector('[data-pb-time]');
        timeSection.querySelector('button[data-action-focus]')?.setAttribute('aria-label', 'Otwórz wybór godziny');
        const fold = this.querySelector('[data-pb-fold]');
        const choice = fold.querySelector('select');
        const gap = this.querySelector('[data-pb-gap]');
        let previousMinute = '';

        this.listeners = new AbortController();
        const { signal } = this.listeners;
        const update = (initial = false) => {
            const allDay = this.dataset.allDayName
                && form.elements.namedItem(this.dataset.allDayName)?.value === '1';
            timeSection.hidden = Boolean(allDay);
            const day = form.elements.namedItem(date.dataset.formengineInputName).value.substring(0, 10);
            const hour = form.elements.namedItem(time.dataset.formengineInputName).value.split('T')[1]?.substring(0, 5);
            const minute = day && hour && !allDay ? day + 'T' + hour : '';
            const value = DateTime.fromISO(minute, { zone });
            const exists = value.isValid && value.toFormat("yyyy-MM-dd'T'HH:mm") === minute;
            const repeat = exists && value.getPossibleOffsets().length === 2;
            if (!repeat || (!initial && previousMinute !== minute)) {
                choice.value = '';
            }
            previousMinute = minute;
            fold.hidden = !repeat;
            choice.disabled = !repeat;
            gap.hidden = !minute || exists;
        };

        for (const input of [date, time]) {
            input.addEventListener('formengine.dp.change', () => queueMicrotask(update), { signal });
            input.addEventListener('change', () => queueMicrotask(update), { signal });
        }
        choice.addEventListener('change', () => FormEngine.markFieldAsChanged(date), { signal });
        // Natywny skrót „Dziś” także korzysta z czasu Berlina i zachowuje stałą datę zegara.
        this.addEventListener('click', event => {
            const button = event.target instanceof Element && event.target.closest('.shortcut-buttons-flatpickr-button');
            if (!button) {
                return;
            }
            const isTime = timeSection.contains(button);
            const picker = (isTime ? time : date)._flatpickr;
            if (!picker) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            const now = DateTime.now().setZone(zone);
            const value = isTime ? this.dataset.timeAnchor + now.toFormat("'T'HH:mm:ss") : now.toISODate() + 'T12:00:00';
            picker.setDate(value, true);
        }, { capture: true, signal });
        form.addEventListener('change', event => {
            const control = event.target;
            if (control instanceof HTMLInputElement && control.type === 'checkbox'
                && control.dataset.formengineInputName === this.dataset.allDayName) {
                // Zmiana FormEngine uaktualnia pole ukryte przełącznika po zdarzeniu.
                queueMicrotask(update);
            }
        }, { signal });
        update(true);
    }

    disconnectedCallback() {
        this.listeners?.abort();
    }
}

customElements.define('polskiberlin-berlin-datetime', BerlinDatetime);
