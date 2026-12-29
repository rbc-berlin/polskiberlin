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
const login = document.querySelector('[data-pb-login]');
for (const fields of document.querySelectorAll('.pb-password-fields')) {
    const password = fields.querySelector('[data-new-password]');
    const repeated = fields.querySelector('[data-repeat-password]');
    const check = () => {
        password.setCustomValidity('');
        if (password.validity.patternMismatch) {
            password.setCustomValidity(password.title);
        }
        repeated.setCustomValidity(repeated.value && repeated.value !== password.value ? 'Wpisz dwa identyczne hasła.' : '');
    };
    fields.addEventListener('input', check);
    check();
}
if (login) {
    const panel = document.querySelector('[data-pb-confirm]');
    const form = panel.querySelector('form');
    const intentField = login.querySelector('[name=intent]');
    const initialIntent = intentField?.value || '';
    function showLoginAction() {
        const intent = location.hash.match(/^#zamiar=((event|organization|place):[1-9][0-9]{0,8}:(like|attend))$/);
        if (intentField) intentField.value = intent?.[1] || initialIntent;
        const proof = location.hash.match(/^#potwierdz=(activate|reset|email|delete)\.([a-f0-9]{64})$/);
        document.querySelector('[data-invalid-link]').hidden = !!proof || !location.hash.startsWith('#potwierdz=');
        panel.hidden = !proof;
        login.hidden = !!proof;
        if (!proof) return;
        const title = {activate:'Aktywuj konto', reset:'Ustaw nowe hasło', email:'Potwierdź nowy adres', delete:'Trwale usuń konto'}[proof[1]];
        panel.querySelector('h2').textContent = title;
        form.elements.purpose.value = proof[1];
        form.elements.proof.value = proof[2];
        for (const block of form.querySelectorAll('[data-proof-fields]')) {
            block.hidden = block.dataset.proofFields !== proof[1];
            block.querySelectorAll('input').forEach(input => input.disabled = block.hidden);
        }
        if (proof[1] === 'activate') showActivationPassword();
        form.querySelector('button').textContent = title;
    }
    function showActivationPassword() {
        const chooseNew = form.elements.activate_new.checked;
        form.querySelector('[data-activation-current]').hidden = chooseNew;
        form.elements.current.disabled = chooseNew;
        form.querySelector('[data-activation-new]').hidden = !chooseNew;
        form.elements.activation_password.disabled = !chooseNew;
        form.elements.activation_repeat.disabled = !chooseNew;
    }
    form.elements.activate_new.addEventListener('change', showActivationPassword);
    login.querySelector('form')?.addEventListener('submit', event => {
        if (event.currentTarget.elements.intent?.value) {
            event.currentTarget.action = location.pathname + location.hash;
        }
    });
    if (panel.dataset.confirmed) history.replaceState(null,'',location.pathname);
    form.addEventListener('submit', () => { form.action = location.pathname + location.hash; });
    showLoginAction();
    window.addEventListener('hashchange',showLoginAction);
}
for (const form of document.querySelectorAll('[data-pb-interaction]')) {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        const message = form.querySelector('[role=status]');
        const group = form.closest('[data-pb-interactions]');
        if (group.getAttribute('aria-busy') === 'true') return;
        const buttons = group.querySelectorAll('button');
        group.setAttribute('aria-busy', 'true');
        for (const control of buttons) control.disabled = true;
        try {
            const response = await fetch(form.action, {method:'POST', body:new FormData(form), credentials:'same-origin', cache:'no-store',
                headers:{'X-PolskiBerlin-Interaction':'1'}});
            const result = new DOMParser().parseFromString(await response.text(),'text/html');
            const state = result.querySelector('[data-pb-result]')?.dataset.pbResult;
            if (!response.ok || !state) throw new Error(result.querySelector('[role=alert]')?.textContent || 'Zaloguj się ponownie i spróbuj jeszcze raz.');
            const resultData = JSON.parse(state);
            const active = resultData.state[form.elements.flag.value];
            button.setAttribute('aria-pressed',String(active));
            form.elements.on.value = active ? '0' : '1';
            for (const count of group.querySelectorAll('[data-pb-count]')) {
                count.textContent = resultData.counts?.[count.dataset.pbCount] ?? '';
            }
            message.textContent = 'Zapisano.';
        } catch (error) {
            message.textContent = error.message;
        } finally {
            group.removeAttribute('aria-busy');
            for (const control of buttons) control.disabled = false;
        }
    });
}
const nav = document.querySelector('.pb-account-nav');
if (nav) {
    const oldLink = [...nav.querySelectorAll('a')].find(link => link.hash === location.hash);
    if (oldLink && !new URL(location.href).searchParams.has('tab')) {
        location.replace(oldLink.href);
    }
    for (const calendar of document.querySelectorAll('[data-account-calendar]')) {
        onOpen(calendar, calendar.querySelector('[data-calendar-status]'), () => showCalendar(calendar));
    }
    for (const map of document.querySelectorAll('[data-account-map]')) {
        onOpen(map, map.querySelector('[data-map-status]'), () => showMap(map));
    }
}

function onOpen(details, status, load) {
    let started = false;
    const open = async () => {
        if (!details.open || started) return;
        started = true;
        status.textContent = 'Wczytywanie…';
        try {
            await load();
        } catch (error) {
            status.textContent = error.message;
            started = false;
        }
    };
    details.addEventListener('toggle', open);
    open();
}

async function privateData(url, signal) {
    const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal});
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Widok jest chwilowo niedostępny.');
    return data;
}

async function showCalendar(details) {
    const [{createPortalCalendar}, {loadAsset}] = await Promise.all([
        import('./calendar.js'), import('./view-assets.js')
    ]);
    await loadAsset('script', details.dataset.calendarScript);
    await loadAsset('script', details.dataset.calendarLocale);
    const status = details.querySelector('[data-calendar-status]');
    let pending;
    const calendar = createPortalCalendar(details.querySelector('[data-calendar]'), {
        initialView: 'dayGridMonth',
        headerToolbar: {left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridDay'},
        events: async (info, success, failure) => {
            pending?.abort();
            const controller = new AbortController();
            pending = controller;
            const url = new URL(details.dataset.url, location.href);
            url.searchParams.set('from', info.startStr.slice(0, 10));
            url.searchParams.set('to', info.endStr.slice(0, 10));
            status.textContent = 'Wczytywanie terminów…';
            try {
                const {events} = await privateData(url, controller.signal);
                if (controller.signal.aborted) return;
                success(events);
                status.textContent = events.length ? '' : 'Brak zapisanych terminów w tym zakresie.';
            } catch (error) {
                if (!controller.signal.aborted) {
                    status.textContent = error.message;
                    failure(error);
                }
            }
        }
    });
    details.addEventListener('toggle', () => { if (details.open) calendar.updateSize(); });
    calendar.render();
}

async function showMap(details) {
    const status = details.querySelector('[data-map-status]');
    const {points} = await privateData(new URL(details.dataset.url, location.href));
    if (!points.length) {
        status.textContent = 'Brak zapisanych lokalizacji z publiczną pozycją.';
        return;
    }
    const {loadAsset} = await import('./view-assets.js');
    const [{createCatalogMap}] = await Promise.all([import('./explore-map.js'), loadAsset('link', details.dataset.mapCss)]);
    details.querySelector('[data-map]').hidden = false;
    const map = await createCatalogMap(details, {current: () => null, ready: () => {}, select: item => location.assign(item.url)});
    map.update(points);
}
