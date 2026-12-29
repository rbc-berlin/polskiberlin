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
for (const form of document.querySelectorAll('[data-submission-form]')) {
    const control = name => form.elements.namedItem(name);
    const kind = control('kind');
    const action = control('action');
    if (!action || !kind) continue;

    const terms = form.querySelector('[data-terms]');
    function update() {
        for (const el of form.querySelectorAll('[data-action]')) el.hidden = el.dataset.action !== action.value;
        for (const el of form.querySelectorAll('[data-kinds]')) el.hidden = !el.dataset.kinds.split(' ').includes(kind.value);
        form.querySelector('[data-online]').hidden = control('format').value === 'onsite';
        form.querySelector('[data-location]').hidden = kind.value === 'organization' || (kind.value === 'event' && control('format').value === 'online');
        const physical = kind.value === 'event' && control('format').value !== 'online';
        form.querySelector('[data-event-venue]').hidden = !physical;
        const rows = [...terms.querySelectorAll('[data-term]')];
        rows.forEach((row, index) => {
            row.querySelector('[data-term-location]').hidden = !physical;
            row.querySelector('[data-term-venue]').hidden = !row.querySelector('[data-own-venue]').checked;
            const allDay = row.querySelector('[data-all-day]').checked;
            for (const el of row.querySelectorAll('[data-clock]')) el.hidden = allDay;
            for (const el of row.querySelectorAll('[name]')) el.name = el.name.replace(/^terms\[\d+\]/, 'terms[' + index + ']');
            row.querySelector('[data-remove]').hidden = rows.length === 1;
        });
        for (const el of form.querySelectorAll('[name]')) el.disabled = Boolean(el.closest('[hidden]'));
        control('rights').required = control('photo').files.length > 0;
    }
    form.addEventListener('change', update);
    form.addEventListener('click', event => {
        if (event.target.closest('[data-add-term]') && terms.children.length < 50) {
            const row = terms.querySelector('[data-term]').cloneNode(true);
            for (const el of row.querySelectorAll('input,select')) {
                if (el.type === 'checkbox') el.checked = false;
                else el.value = '';
            }
            terms.append(row);
            update();
            row.querySelector('input[type=date]').focus();
        }
        if (event.target.closest('[data-remove]') && terms.children.length > 1) {
            event.target.closest('[data-term]').remove();
            update();
        }
    });
    update();
}
