/* Firmendaten: neues anbietendes Unternehmen (Nutzerauftrag 16.11.2026).
   Prüft vor dem Speichern Pflichtangaben, Präfixformat und vergebene Präfixe; Fehler am Feld (globaler Pflichtfeldfehler 20.10.2026).
   Die serverseitige Prüfung bleibt verbindlich. */
(() => {
    'use strict';
    const box = document.querySelector('[data-new-company]');
    const form = box ? box.closest('form') : null;
    if (!box || !form) return;
    const field = name => box.querySelector(`[name="new_company[${name}]"]`);
    const errorOf = name => box.querySelector(`[data-new-company-error="${name}"]`);
    let taken = [];
    try { taken = JSON.parse(box.dataset.companyPrefixes || '[]').map(value => String(value).toUpperCase()); } catch (e) { taken = []; }
    const pattern = /^[A-Z0-9_-]{1,20}$/;
    const show = (name, text) => {
        const control = field(name), error = errorOf(name);
        if (!control || !error) return;
        error.textContent = text;
        error.hidden = !text;
        if (text) control.setAttribute('aria-invalid', 'true'); else control.removeAttribute('aria-invalid');
    };
    const check = () => {
        const name = field('name').value.trim();
        const prefix = field('prefix').value.trim().toUpperCase();
        const errors = {name: '', prefix: ''};
        if (name !== '' || prefix !== '') {
            if (name === '') errors.name = 'Bitte den Firmennamen angeben.';
            else if (name.length > 190) errors.name = 'Der Firmenname darf höchstens 190 Zeichen lang sein.';
            if (prefix === '') errors.prefix = 'Bitte ein Präfix angeben.';
            else if (!pattern.test(prefix)) errors.prefix = 'Nur Buchstaben A–Z, Ziffern, „-“ und „_“, höchstens 20 Zeichen.';
            else if (taken.includes(prefix)) errors.prefix = `Das Präfix „${prefix}“ ist bereits vergeben.`;
        }
        return errors;
    };
    const refresh = () => {
        const errors = check();
        ['name', 'prefix'].forEach(name => { if (field(name).getAttribute('aria-invalid') === 'true' || !errorOf(name).hidden) show(name, errors[name]); });
    };
    ['name', 'prefix'].forEach(name => field(name).addEventListener('input', refresh));
    field('prefix').addEventListener('blur', () => { field('prefix').value = field('prefix').value.trim().toUpperCase(); });
    form.addEventListener('submit', event => {
        const errors = check();
        show('name', errors.name);
        show('prefix', errors.prefix);
        const first = ['name', 'prefix'].find(name => errors[name]);
        if (!first) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        field(first).scrollIntoView({block: 'center', behavior: 'smooth'});
        field(first).focus({preventScroll: true});
    }, true);
    // Serverseitiger Feldfehler: zum ersten betroffenen Feld springen.
    const serverError = ['name', 'prefix', 'scope'].find(name => errorOf(name) && !errorOf(name).hidden);
    if (serverError) {
        field(serverError).scrollIntoView({block: 'center'});
        field(serverError).focus({preventScroll: true});
    }
})();
