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
for (const list of document.querySelectorAll('[data-pb-terms]')) {
    const update = () => {
        if (list.scrollHeight > list.clientHeight + 1) list.tabIndex = 0;
        else list.removeAttribute('tabindex');
    };
    update();
    new ResizeObserver(update).observe(list);
}

// Obsługa odnośników dodawanych w przeglądarce, w tym atrybucji map.
function preparePortalLink(link) {
    if (!(link instanceof HTMLAnchorElement) || !/^https?:$/.test(link.protocol)) return;
    const host = link.hostname.toLowerCase().replace(/\.$/, '');
    if ([location.hostname, 'polski.berlin', 'www.polski.berlin'].includes(host)) return;
    link.target = '_blank';
    link.relList.remove('opener');
    link.relList.add('nofollow', 'noopener', 'noreferrer');
}

function preparePortalLinks(root) {
    if (root.nodeType !== Node.ELEMENT_NODE) return;
    if (root.matches('a[href]')) preparePortalLink(root);
    root.querySelectorAll('a[href]').forEach(preparePortalLink);
}

preparePortalLinks(document.body);
new MutationObserver(records => {
    for (const record of records) {
        if (record.type === 'attributes') preparePortalLink(record.target);
        else record.addedNodes.forEach(preparePortalLinks);
    }
}).observe(document.body, {subtree: true, childList: true, attributeFilter: ['href']});
