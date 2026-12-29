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
const pending = new Map();

export function loadAsset(tag, url) {
    const key = tag + ':' + url;
    if (!pending.has(key)) {
        pending.set(key, new Promise((resolve, reject) => {
            const element = document.createElement(tag);
            element.addEventListener('load', resolve, {once: true});
            element.addEventListener('error', () => {
                element.remove();
                reject(new Error('Nie udało się wczytać widoku. Spróbuj ponownie.'));
            }, {once: true});
            if (tag === 'script') {
                element.src = url;
            } else {
                element.rel = 'stylesheet';
                element.href = url;
            }
            document.head.append(element);
        }).catch(error => {
            pending.delete(key);
            throw error;
        }));
    }
    return pending.get(key);
}
