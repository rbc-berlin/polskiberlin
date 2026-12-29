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
const root = document.querySelector('.pb-explore');
if (root) initialize(root);

function initialize(root) {
    const find = selector => root.querySelector(selector);
    const mode = root.dataset.mode;
    const form = find('form');
    const narrow = matchMedia('(max-width: 760px)');
    const status = find('[data-status]');
    const names = { month: 'dayGridMonth', day: 'timeGridDay', year: 'multiMonthYear' };
    let result = JSON.parse(root.dataset.result);
    let params = new URLSearchParams(location.search);
    let previousKinds = null;
    let activeRequest = null;
    let revision = 0;
    let resultRevision = 0;
    let calendar;
    let calendarSync = false;
    let monthRequest;
    let monthKey = '';
    let monthSummary = null;
    let overlayRequest;
    let overlayError = '';
    root.classList.add('is-interactive');
    let selectedId = '';
    let areaMap;
    let mapLoading = false;
    let calendarLoading = false;
    let pendingMapSelection = '';
    const mapPanel = find('[data-panel="map"]');
    const calendarPanel = find('[data-panel="calendar"]');
    const initialDate = result.today;
    const defaultPanel = mode === 'search' ? 'list' : mode;
    const kinds = [...form.querySelectorAll('[name="kind[]"]')];

    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text != null) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function localUrl(state) {
        return location.pathname + (state.size ? '?' + state : '');
    }
    function syncForm() {
        for (const input of form.elements) {
            if (!input.name || input.type === 'submit') continue;
            if (input.type === 'checkbox') {
                input.checked = (params.get('kinds') || '').split(',').includes(input.value);
            } else {
                input.value = params.get(input.name) || '';
            }
        }
        if (find('[data-area]')) find('[data-area]').checked = params.has('bbox');
        status.textContent = mode !== 'calendar' && (params.has('from') || params.has('to'))
            ? 'Wybrana data zawęża wyniki do wydarzeń.' : '';
    }
    function updateLinks() {
        for (const link of document.querySelectorAll('.pb-navigation a[href]')) {
            const target = new URL(link.href);
            const slug = target.pathname.split('/').pop();
            if (!['szukaj','mapa','kalendarz'].includes(slug)) continue;
            const state = new URLSearchParams(params);
            for (const field of ['panel','p','view','anchor']) state.delete(field);
            if (slug === 'kalendarz' && params.has('from')) {
                state.set('anchor',params.get('from'));
                state.set('view','day');
            } else if (mode === 'calendar' && params.get('view') === 'day') {
                state.set('from',params.get('anchor') || initialDate);
                state.set('to',state.get('from'));
                state.set('range','all');
            }
            target.search = state;
            link.href = target;
        }
    }
    function panels() {
        updateLinks();
        const panel = params.get('panel') || defaultPanel;
        find('.pb-mobile-panels').hidden = !narrow.matches;
        for (const section of root.querySelectorAll('[data-panel]')) {
            section.hidden = narrow.matches && section.dataset.panel !== panel;
        }
        for (const button of root.querySelectorAll('[data-panel-button]')) {
            button.setAttribute('aria-pressed', String(button.dataset.panelButton === panel));
        }
        if (mapPanel && !mapPanel.hidden) {
            if (areaMap) {
                areaMap.update(result.mapFeatures);
                requestAnimationFrame(() => areaMap.resize());
            } else {
                openMap();
            }
        }
        if (calendarPanel && !calendarPanel.hidden) {
            if (calendar) {
                requestAnimationFrame(() => calendar.updateSize());
            } else {
                openCalendar();
            }
        }
    }
    async function apply(next, historyMode = 'push', focusId = '') {
        const withDate = next.has('from') || next.has('to');
        const hadDate = params.has('from') || params.has('to');
        if (historyMode !== 'restore' && withDate && !hadDate) previousKinds = params.get('kinds') || '';
        if (withDate) next.set('kinds', 'event');
        if (!withDate && hadDate && historyMode !== 'restore' && previousKinds !== null) {
            if (previousKinds) next.set('kinds',previousKinds); else next.delete('kinds');
            previousKinds = null;
        }
        const id = ++revision;
        activeRequest?.abort();
        activeRequest = new AbortController();
        overlayRequest?.abort();
        overlayRequest = null;
        overlayError = '';
        if (historyMode !== 'restore') history[historyMode + 'State']({}, '', localUrl(next));
        params = next;
        syncForm();
        panels();
        syncCalendar();
        const month = monthFilters();
        const monthChanged = month !== null && (month.toString() !== monthKey || !monthSummary);
        if (monthChanged) {
            monthRequest?.abort();
            monthRequest = null;
            monthSummary = null;
            paintMonth();
            find('[data-agenda]').textContent = 'Wczytywanie terminów…';
        } else if (month) {
            paintMonth();
        }
        areaMap?.restore(params.get('bbox'));
        const api = new URL(root.dataset.api, location.href);
        api.search = next;
        api.searchParams.set('api', 'v1');
        api.searchParams.set('mode', mode);
        api.searchParams.set('projection', mode === 'calendar' ? 'calendar' : 'map');
        if (monthChanged) api.searchParams.set('monthAnchor', month.get('anchor'));
        root.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(api, {signal: activeRequest.signal, headers: {Accept: 'application/json'}});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Nie udało się pobrać wyników.');
            if (id !== revision) return;
            result = data;
            resultRevision = id;
            if (monthChanged && month.toString() === monthFilters()?.toString()) {
                monthKey = month.toString();
                monthSummary = data.monthSummary;
                paintMonth();
                agenda();
            }
            selectedId = focusId;
            render();
            if (!monthChanged) refreshMonth();
            if (focusId) highlight(focusId, true);
        } catch (error) {
            if (id === revision && error.name !== 'AbortError') {
                const message = error instanceof TypeError || error instanceof SyntaxError
                    ? 'Nie udało się pobrać wyników.' : error.message;
                result = {...result, error:message, items: [], mapFeatures: [], calendarOccurrences: [], limited:{}, overlayNext:{},
                    totals: {items:0, locations:0, occurrences:0}, pagination:{page:1,pages:1}};
                render();
                if (monthChanged) find('[data-agenda]').textContent = message;
            }
        } finally {
            if (id === revision) root.removeAttribute('aria-busy');
        }
    }
    function change(values, historyMode) {
        const next = new URLSearchParams(params);
        next.delete('p');
        for (const [key,value] of Object.entries(values)) {
            if (value) next.set(key,value); else next.delete(key);
        }
        return apply(next,historyMode);
    }
    function submit() {
        const next = new URLSearchParams(params);
        next.delete('p');
        next.delete('kind[]');
        for (const input of form.elements) {
            if (input.name && input.type !== 'checkbox') next.delete(input.name);
        }
        for (const [key,value] of new FormData(form)) {
            if (key !== 'kind[]' && value.trim()) next.set(key, value.trim());
        }
        const values = kinds.filter(k => k.checked).map(k => k.value);
        if (values.length) next.set('kinds', values.join(',')); else next.delete('kinds');
        if (mode === 'search' && (next.get('from') !== params.get('from') || next.get('to') !== params.get('to'))) {
            const date = next.get('from') || next.get('to');
            if (date) next.set('anchor', date);
        }
        apply(next);
    }
    form.addEventListener('submit', event => { event.preventDefault(); submit(); });
    form.addEventListener('change', event => { if (event.target.type !== 'search') submit(); });
    find('[data-clear]').addEventListener('click', event => { event.preventDefault(); previousKinds = null; apply(new URLSearchParams()); });
    window.addEventListener('popstate', () => apply(new URLSearchParams(location.search),'restore'));
    narrow.addEventListener('change', panels);
    root.querySelectorAll('[data-panel-button]').forEach(button => button.addEventListener('click', () => {
        params.set('panel',button.dataset.panelButton);
        history.pushState({},'',localUrl(params));
        panels();
        if (button.dataset.panelButton === 'calendar' && calendar) {
            syncCalendar();
            refreshMonth();
        }
    }));
    function highlight(id, scroll) {
        selectedId = id;
        for (const card of find('[data-items]').children) {
            card.classList.toggle('is-selected',card.dataset.id === id);
            if (scroll && card.dataset.id === id) card.scrollIntoView({block:'nearest'});
        }
    }
    function selectFromMap(item) {
        const next = new URLSearchParams(params);
        if (narrow.matches) next.set('panel','list');
        next.set('p',item.page);
        if (result.pagination.page !== item.page || narrow.matches) apply(next,'push',item.itemId);
        else highlight(item.itemId,true);
    }
    function render() {
        const limits = result.limited || {};
        status.textContent = result.error || ((limits.map || limits.calendar)
            ? 'Na mapie lub w kalendarzu wyświetlono część danych. Doładuj kolejną porcję lub zawęź filtry.'
            : (mode !== 'calendar' && (params.has('from') || params.has('to')) ? 'Wybrana data zawęża wyniki do wydarzeń.' : ''));
        const container = find('[data-items]');
        container.replaceChildren();
        const onMap = new Set(result.mapFeatures.map(point => point.itemId));
        for (const item of result.items) {
            const card = element('article',null,'pb-hit');
            card.dataset.id = item.id;
            const label = element('span',item.label,'pb-hit-kind');
            label.dataset.kind = item.type;
            const link = element('a',item.title);
            link.href = item.url;
            const title = element('h3');
            title.append(link);
            if (item.image) {
                const imageLink = element('a',null,'pb-hit-picture');
                imageLink.href = item.url;
                imageLink.setAttribute('aria-label',item.title);
                const image = element('img');
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
                if (item.imageVariants?.width) {
                    image.width = item.imageVariants.width;
                    image.height = item.imageVariants.height;
                    if (item.imageVariants.srcset) {
                        image.sizes = item.imageVariants.sizes;
                        image.srcset = item.imageVariants.srcset;
                    }
                }
                image.src = item.image;
                imageLink.append(image);
                card.append(imageLink);
            }
            card.append(label,title);
            if (item.nextOccurrence) {
                const time = element('time',formatDate(item.nextOccurrence));
                time.dateTime = item.nextOccurrence;
                card.append(time);
            }
            if (item.summary) card.append(element('p',item.summary));
            if (item.district) card.append(element('small',item.district));
            if (onMap.has(item.id) && mapPanel) {
                const show = element('button','Pokaż na mapie');
                show.type = 'button';
                show.onclick = () => {
                    pendingMapSelection = item.id;
                    if (narrow.matches) find('[data-panel-button=map]').click();
                    highlight(item.id,false);
                    showPendingPoint();
                };
                card.append(show);
            }
            container.append(card);
        }
        if (!result.items.length && !result.error) {
            container.append(element('p','Brak wyników. Zmień filtry lub wyszukiwaną frazę.','pb-empty'));
        }
        find('[data-count]').textContent = result.error ? '' : result.totals.items;
        find('[data-unit-counts]').textContent = result.error ? ''
            : 'Lokalizacje na mapie: ' + result.totals.locations + ' · Terminy: ' + result.totals.occurrences;
        const nav = find('[data-pages]');
        nav.replaceChildren();
        const {page,pages} = result.pagination;
        if (pages > 1) {
            for (const [num,title] of [[page-1,'Poprzednia'],[page,'Strona '+page+' z '+pages],[page+1,'Następna']]) {
                if (num < 1 || num > pages) continue;
                if (num === page) { nav.append(element('span',title)); continue; }
                const next = new URLSearchParams(params);
                next.set('p',num);
                const link = element('a',title);
                link.href = localUrl(next);
                link.onclick = event => { event.preventDefault(); apply(next); };
                nav.append(link);
            }
        }
        if (mode === 'calendar') calendar?.batchRendering(() => {
            calendar.removeAllEvents();
            calendar.addEventSource(result.calendarOccurrences.map(term => ({
                id:String(term.occurrenceId),title:term.title,url:term.url,
                start:term.startsAt, ...(term.endsAt ? {end:term.endsAt} : {}), allDay:term.allDay
            })));
        });
        if (mapPanel && !mapPanel.hidden) areaMap?.update(result.mapFeatures);
        highlight(selectedId,false);
        renderOverlayControl();
    }

    function renderOverlayControl() {
        const type = mode === 'calendar' ? 'calendar' : 'map';
        const control = find('[data-more-overlay]');
        if (!control) return;
        const offset = result.overlayNext?.[type];
        control.replaceChildren();
        if (offset == null) return;
        if (overlayError) control.append(element('p',overlayError));
        const button = element('button',type === 'map' ? 'Wczytaj więcej lokalizacji' : 'Wczytaj więcej terminów','pb-button pb-button-outline');
        button.type = 'button';
        button.disabled = Boolean(overlayRequest);
        button.onclick = () => moreOverlay(type, offset);
        control.append(button);
    }

    async function moreOverlay(type, offset) {
        if (overlayRequest) return;
        const request = new AbortController();
        const id = revision;
        overlayRequest = request;
        overlayError = '';
        renderOverlayControl();
        const api = new URL(root.dataset.api, location.href);
        api.search = params;
        for (const [key,value] of Object.entries({api:'v1', mode, projection:type, overlayOffset:offset})) {
            api.searchParams.set(key,value);
        }
        try {
            const response = await fetch(api,{signal:request.signal, headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok) throw new Error(data.error);
            if (id !== revision || request !== overlayRequest) return;
            if (['items','locations','occurrences'].some(key => data.totals[key] !== result.totals[key])) {
                overlayError = 'Wyniki się zmieniły. Użyj przycisku Szukaj, aby odświeżyć widok.';
                return;
            }
            const field = type === 'map' ? 'mapFeatures' : 'calendarOccurrences';
            const identity = type === 'map' ? 'featureId' : 'occurrenceId';
            result[field] = [...new Map([...result[field], ...data[field]].map(item => [item[identity], item])).values()];
            result.overlayNext[type] = data.overlayNext[type];
            result.limited[type] = data.limited[type];
            render();
        } catch (error) {
            if (id === revision && error.name !== 'AbortError') overlayError =
                error instanceof TypeError || error instanceof SyntaxError ? 'Nie udało się wczytać kolejnej porcji.' : error.message;
        } finally {
            if (request === overlayRequest) {
                overlayRequest = null;
                renderOverlayControl();
            }
        }
    }

    function monthFilters() {
        if (mode !== 'search' || !calendar || calendarPanel.hidden) return null;
        const filters = new URLSearchParams(params);
        for (const key of ['from','to','p','sort','view','panel']) filters.delete(key);
        filters.set('anchor', calendar.getDate().toISOString().slice(0,7) + '-01');
        filters.set('mode','month');
        filters.set('api','v1');
        filters.sort();
        return filters;
    }
    async function refreshMonth() {
        const filters = monthFilters();
        if (!filters) return;
        const key = filters.toString();
        if (monthKey === key && monthSummary) { paintMonth(); return; }
        if (monthKey === key && monthRequest) return;
        monthRequest?.abort();
        monthRequest = new AbortController();
        const request = monthRequest;
        monthKey = key;
        monthSummary = null;
        paintMonth();
        const api = new URL(root.dataset.api, location.href);
        api.search = filters;
        const panel = find('[data-agenda]');
        panel.textContent = 'Wczytywanie terminów…';
        try {
            const response = await fetch(api, {signal:request.signal});
            if (!response.ok) throw new Error();
            const summary = await response.json();
            if (request !== monthRequest) return;
            monthSummary = summary;
            paintMonth();
            agenda();
        } catch (error) {
            if (request !== monthRequest || error.name === 'AbortError') return;
            monthKey = '';
            panel.textContent = 'Nie udało się pobrać terminów miesiąca. ';
            const retry = element('button','Ponów');
            retry.type = 'button';
            retry.onclick = refreshMonth;
            panel.append(retry);
        } finally {
            if (monthRequest === request) monthRequest = null;
        }
    }

    function paintMonth() {
        const from = params.get('from') || params.get('to');
        const to = params.get('to') || from;
        for (const cell of root.querySelectorAll('.fc-daygrid-day[data-date]')) {
            const link = cell.querySelector('.fc-daygrid-day-number');
            if (!link) continue;
            const day = cell.dataset.date;
            const selected = Boolean(from && day >= from && day <= to);
            cell.classList.toggle('pb-chosen-day',selected);
            link.setAttribute('aria-pressed',String(selected));
            const count = monthSummary?.days[day];
            let badge = link.querySelector('.pb-day-count');
            if (count) {
                if (!badge) {
                    badge = element('span',null,'pb-day-count');
                    badge.setAttribute('aria-hidden','true');
                    link.append(badge);
                }
                badge.textContent = String(count);
            } else badge?.remove();
            link.dataset.dayLabel ||= link.getAttribute('aria-label') || day;
            link.setAttribute('aria-label', link.dataset.dayLabel + (count ? ', liczba terminów: ' + count : ''));
        }
    }

    function agenda() {
        const panel = find('[data-agenda]');
        if (!panel || !calendar || !monthSummary) return;
        const terms = monthSummary.agenda;
        panel.replaceChildren(element('h3','W tym miesiącu'));
        for (const term of terms) {
            const link = element('a',term.title);
            link.href = term.url;
            panel.append(element('time',formatDate(term.startsAt)),link);
        }
        if (!terms.length) panel.append(element('p','Brak terminów dla wybranych filtrów.'));
    }
    function formatDate(value) {
        return new Intl.DateTimeFormat('pl-PL',{timeZone:'Europe/Berlin',day:'numeric',month:'short',year:'numeric',
            ...(value.length > 10 ? {hour:'2-digit',minute:'2-digit'} : {})}).format(new Date(value));
    }
    function dayClick(value) {
        if (mode === 'calendar') change({view:'day',anchor:value});
        else change({from:value,to:value,anchor:value});
    }
    function syncCalendar() {
        if (!calendar || calendarPanel.hidden) return;
        const view = mode === 'calendar' ? names[params.get('view') || 'month'] : names.month;
        const anchor = params.get('anchor') || (mode === 'search' && (params.get('from') || params.get('to'))) || initialDate;
        calendarSync = true;
        calendar.changeView(view,anchor);
        calendarSync = false;
    }
    function setupCalendar(createPortalCalendar) {
        const full = mode === 'calendar';
        calendar = createPortalCalendar(find('[data-calendar]'),{
            now:initialDate,
            initialView:full ? names[params.get('view') || 'month'] : names.month,
            initialDate:params.get('anchor') || params.get('from') || params.get('to') || initialDate,
            headerToolbar:{left:'prev,next today',center:'title',right:full?'multiMonthYear,dayGridMonth,timeGridDay':''},
            
            dayMaxEvents:full?3:1,eventDisplay:full?'auto':'background',
            multiMonthMinWidth:230,navLinks:true,
            navLinkDayClick:date => dayClick(date.toISOString().slice(0,10)),
            dateClick:info => dayClick(info.dateStr.slice(0,10)),
            datesSet:info => {
                if (calendarSync || !calendar) return;
                const anchor = calendar.getDate().toISOString().slice(0,10);
                const view = Object.keys(names).find(key => names[key] === info.view.type);
                if (full) {
                    if (view === (params.get('view') || 'month') && anchor === (params.get('anchor') || initialDate)) return;
                    change({view,anchor});
                } else if (anchor !== (params.get('anchor') || params.get('from') || params.get('to') || initialDate)) {
                    params.set('anchor',anchor);
                    history.pushState({},'',localUrl(params));
                    refreshMonth();
                }
            }
        });
        calendarSync = true;
        calendar.render();
        calendarSync = false;
    }

    function loadError(status, retry) {
        status.textContent = 'Nie udało się wczytać widoku. ';
        const button = element('button', 'Ponów');
        button.type = 'button';
        button.onclick = retry;
        status.append(button);
    }

    function showPendingPoint() {
        if (pendingMapSelection && areaMap?.ready()) {
            areaMap.show(pendingMapSelection);
            pendingMapSelection = '';
        }
    }

    async function openMap() {
        if (mapLoading || mapPanel.hidden) return;
        const message = find('[data-map-status]');
        mapLoading = true;
        message.textContent = 'Wczytywanie mapy…';
        try {
            const {loadAsset} = await import('./view-assets.js');
            const [{createCatalogMap}] = await Promise.all([
                import('./explore-map.js'), loadAsset('link', root.dataset.mapCss)
            ]);
            if (mapPanel.hidden) return;
            areaMap = await createCatalogMap(root, {
                select: selectFromMap,
                ready: () => { render(); showPendingPoint(); },
                bounds: bbox => change({bbox}),
                current: () => params.get('bbox')
            });
            areaMap.update(result.mapFeatures);
            showPendingPoint();
        } catch (error) {
            loadError(message, openMap);
        } finally {
            mapLoading = false;
        }
    }

    async function openCalendar() {
        if (calendarLoading || calendarPanel.hidden) return;
        const message = find('[data-calendar-status]');
        calendarLoading = true;
        message.textContent = 'Wczytywanie kalendarza…';
        try {
            const [{createPortalCalendar}, {loadAsset}] = await Promise.all([
                import('./calendar.js'), import('./view-assets.js')
            ]);
            await loadAsset('script', root.dataset.calendarScript);
            await loadAsset('script', root.dataset.calendarLocale);
            if (calendarPanel.hidden) return;
            setupCalendar(createPortalCalendar);
            message.textContent = '';
            if (resultRevision !== revision) {
                render();
                return;
            }
            if (result.monthSummary && mode === 'search') {
                monthKey = monthFilters().toString();
                monthSummary = result.monthSummary;
                paintMonth();
                agenda();
            } else if (!result.error) {
                refreshMonth();
            }
            render();
        } catch (error) {
            loadError(message, openCalendar);
        } finally {
            calendarLoading = false;
        }
    }
    for (const key of new Set(params.keys())) {
        if (key === 'kind[]') { params.set('kinds',params.getAll(key).join(',')); params.delete(key); }
    }
    if ((params.has('from') || params.has('to')) && params.get('kinds') !== 'event') {
        params.set('kinds','event');
        history.replaceState({},'',localUrl(params));
    }
    if (narrow.matches) find('.pb-filter-panel').open = false;
    syncForm();
    panels();
    render();
}
