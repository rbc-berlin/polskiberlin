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
import {Map,Marker,NavigationControl} from '../../Vendor/maplibre-6.0.0/maplibre-gl.mjs';
const status = document.querySelector('[role=status]');
window.addEventListener('message',openPicker);
function openPicker(event) {
    if (event.source !== parent || event.origin !== location.origin || event.data?.type !== 'pb-place-open') return;
    window.removeEventListener('message',openPicker);
    initialize(event.data.style);
}
function initialize(style) {
try {
    const map = new Map({container:document.querySelector('main'),style,
        center:[13.405,52.52],zoom:10,attributionControl:{compact:false}});
    map.addControl(new NavigationControl());
    let marker;
    map.on('error',() => { status.textContent = 'Podkład jest niedostępny. Wpisz współrzędne w formularzu.'; });
    map.on('load',() => { status.textContent = 'Kliknij na mapie, aby wskazać punkt.'; });
    map.on('click',event => {
        parent.postMessage({type:'pb-place-point',latitude:event.lngLat.lat,longitude:event.lngLat.lng},location.origin);
    });
    window.addEventListener('message',event => {
        if (event.origin !== location.origin || event.source !== parent || event.data?.type !== 'pb-place-confirm') return;
        const xy = event.data.point;
        if (!Array.isArray(xy) || xy.length !== 2 || !xy.every(Number.isFinite)) return;
        marker?.remove();
        marker = new Marker().setLngLat(xy).addTo(map);
        status.textContent = 'Punkt wpisany do formularza.';
    });
} catch {
    status.textContent = 'Mapa jest niedostępna. Wpisz współrzędne w formularzu.';
}
}
