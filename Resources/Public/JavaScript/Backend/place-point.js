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
// Przełączamy pola wewnątrz jednego rekordu IRRE bez zapisywania niepełnego formularza.
class EventLocationFields extends HTMLElement {
    connectedCallback() {
        const form = this.closest('form');
        const field = key => form?.elements.namedItem(this.dataset.field.replace(/\[longitude\]$/, '[' + key + ']'));
        this.mode = field('location_mode');
        if (!this.mode) return;
        const sections = [];
        for (const [mode, keys] of Object.entries({
            custom: this.dataset.custom.split(','),
            catalog: ['default_place', 'location_note', 'place_override']
        })) {
            for (const key of keys) {
                const section = field(key)?.closest('fieldset.form-section');
                if (section) sections.push({section, mode});
            }
        }
        this.update = () => {
            for (const {section, mode} of sections) {
                const inactive = mode !== this.mode.value;
                section.hidden = inactive;
                section.disabled = inactive;
            }
        };
        this.mode.addEventListener('change', this.update);
        this.update();
    }

    disconnectedCallback() {
        this.mode?.removeEventListener('change', this.update);
    }
}
if (!customElements.get('pb-event-location')) customElements.define('pb-event-location', EventLocationFields);

class PlacePoint extends HTMLElement {
    connectedCallback() {
        this.receive = event => {
            if (event.origin !== location.origin || event.source !== this.frame?.contentWindow || event.data?.type !== 'pb-place-point') return;
            const {latitude,longitude} = event.data;
            if (!Number.isFinite(latitude) || !Number.isFinite(longitude) || Math.abs(latitude)>90 || Math.abs(longitude)>180) return;
            const form = this.closest('form');
            const name = key => this.dataset.field.replace(/\[longitude\]$/, '[' + key + ']');
            const fields = ['latitude','longitude'].map(key => form.querySelector('[data-formengine-input-name="' + CSS.escape(name(key)) + '"]'));
            const status = this.querySelector('p');
            if (fields.some(field => !field || field.disabled || field.readOnly)) {
                status.textContent = 'Włącz oba pola współrzędnych, aby wskazać punkt.';
                return;
            }
            // FormEngine przesyła NULL, jeśli przełącznik pola pozostaje wyłączony.
            const switches = fields.map(field => field.closest('fieldset.form-section')
                ?.querySelector('input[type="checkbox"][name^="control[active]"]'));
            if (switches.some(control => control?.disabled)) {
                status.textContent = 'Nie można zmienić współrzędnych w tym formularzu.';
                return;
            }
            for (const control of switches) {
                if (control && !control.checked) control.click();
            }
            const digits = form.elements.namedItem(name('geo_precision'))?.value === 'approximate' ? 2 : 7;
            const values = [latitude,longitude].map(n => n.toFixed(digits));
            fields.forEach((field,i) => {
                field.value = values[i];
                field.dispatchEvent(new Event('input',{bubbles:true}));
                field.dispatchEvent(new Event('change',{bubbles:true}));
            });
            this.frame.contentWindow.postMessage({type:'pb-place-confirm',point:values.map(Number).reverse()},location.origin);
            status.textContent = 'Wybrany punkt: ' + values.join(', ') + '. Zapisz formularz, aby zachować zmianę.';
        };
        window.addEventListener('message',this.receive);
        this.querySelector('button').onclick = () => {
            const area = this.querySelector('div');
            area.hidden = !area.hidden;
            this.querySelector('button').setAttribute('aria-expanded',String(!area.hidden));
            if (!this.frame) {
                this.frame = document.createElement('iframe');
                this.frame.src = this.dataset.picker;
                this.frame.referrerPolicy = 'no-referrer';
                this.frame.addEventListener('load', () => {
                    this.frame.contentWindow.postMessage({type:'pb-place-open',style:this.dataset.style},location.origin);
                });
                this.frame.title = 'Wskaż położenie miejsca';
                this.frame.width = '100%';
                this.frame.height = '320';
                area.append(this.frame);
            }
        };
    }
    disconnectedCallback() { window.removeEventListener('message',this.receive); }
}
if (!customElements.get('pb-place-point')) customElements.define('pb-place-point',PlacePoint);
