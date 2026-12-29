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
const menuButton = document.querySelector('[data-pb-menu]');
if (menuButton instanceof HTMLButtonElement) {
    const menu = document.getElementById(menuButton.getAttribute('aria-controls'));
    function setMenu(open) {
        menu.classList.toggle('is-open', open);
        menuButton.setAttribute('aria-expanded', String(open));
    }
    menuButton.addEventListener('click', () => setMenu(!menu.classList.contains('is-open')));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.classList.contains('is-open')) {
            setMenu(false);
            menuButton.focus();
        }
    });
}

document.querySelectorAll('[data-pb-share]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.dataset.pbShare;
        const status = button.parentElement.querySelector('[role="status"]');
        try {
            if (navigator.share) {
                await navigator.share({ title: document.title, url });
            } else if (navigator.clipboard) {
                await navigator.clipboard.writeText(url);
                status.textContent = 'Link skopiowany.';
            } else {
                status.textContent = url;
            }
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = url;
        }
    });
});
