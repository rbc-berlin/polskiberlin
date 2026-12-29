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
import {loadAsset} from './view-assets.js';

async function showLocations(section) {
    const container = section.querySelector('.pb-mini-surface');
    const status = section.querySelector('[role="status"]');
    const points = JSON.parse(section.dataset.pbMap);
    let map;
    function unavailable() {
        map?.remove();
        container.hidden = true;
        status.textContent = 'Mapa jest chwilowo niedostępna.';
    }
    try {
        const [lib] = await Promise.all([
            import(section.dataset.mapModule), loadAsset('link', section.dataset.mapCss)
        ]);
        map = new lib.Map({
            container, style: section.dataset.style, center: points[0], zoom: 14,
            renderWorldCopies: false, scrollZoom: false, attributionControl: {compact: true},
            locale: {
                'Map.Title': 'Mapa lokalizacji', 'NavigationControl.ZoomIn': 'Powiększ mapę',
                'NavigationControl.ZoomOut': 'Pomniejsz mapę', 'AttributionControl.ToggleAttribution': 'Źródła mapy'
            }
        });
        map.addControl(new lib.NavigationControl({showCompass: false}));
        const bounds = new lib.LngLatBounds();
        for (const point of points) {
            bounds.extend(point);
            new lib.Marker({color: '#c80010', scale: .88}).setLngLat(point).addTo(map);
        }
        if (points.length > 1) map.fitBounds(bounds, {padding: 48, maxZoom: 15, duration: 0});
        const timer = setTimeout(unavailable, 20000);
        map.once('load', () => {
            clearTimeout(timer);
            status.textContent = '';
        });
        map.on('error', event => {
            if (!event.sourceId && !event.tile && !map.isStyleLoaded()) {
                clearTimeout(timer);
                unavailable();
            }
        });
    } catch {
        unavailable();
    }
}

const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        observer.unobserve(entry.target);
        showLocations(entry.target);
    }
}, {rootMargin: '280px'});
document.querySelectorAll('[data-pb-map]').forEach(section => observer.observe(section));
