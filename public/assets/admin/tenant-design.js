(() => {
    'use strict';
    const form = document.querySelector('[data-design-dirty]');
    if (!form) return;
    let dirty = false;
    const fields = [...form.querySelectorAll('[data-design-field]')];
    const ownDrafts = new WeakMap();
    const syncDropdown = (field) => {
        const select = field.querySelector('select');
        const trigger = field.querySelector('.wc-dropdown__trigger');
        if (!select || !trigger) return;
        trigger.disabled = select.disabled;
        if (select.disabled) window.WcDropdown?.close(field.querySelector('[data-wc-dropdown]'), false);
    };
    const updateSource = (field) => {
        const source = field.querySelector('input[name="own[]"]');
        if (!source) return;
        const value = field.querySelector('[name^="values["]');
        const own = source.checked;
        if (value) {
            if (!own && !value.disabled) ownDrafts.set(field, value.value);
            value.value = own ? (ownDrafts.get(field) ?? value.value) : field.dataset.baseValue;
            value.disabled = source.disabled || !own;
            // Keep the shared dropdown's visible label and disabled state in sync.
            value.dispatchEvent(new Event('change', {bubbles: true}));
            syncDropdown(field);
        }
        const upload = field.querySelector('input[name="logo"]');
        const remove = field.querySelector('input[name="remove_logo"]');
        if (upload) {
            upload.disabled = source.disabled || !own;
            remove.disabled = upload.disabled;
            if (!own) { upload.value = ''; remove.checked = false; }
            const logo = field.querySelector('[data-design-logo]');
            const url = own ? (ownDrafts.get(field) ?? '') : field.dataset.baseValue;
            logo.hidden = !url;
            if (url) logo.src = url;
            field.querySelector('[data-design-no-logo]').hidden = !!url;
        }
        field.querySelector('[data-design-source]').textContent = own ? 'Eigene Werte' : 'Grundwert verwenden';
    };
    fields.forEach(field => {
        const value = field.querySelector('[name^="values["]');
        const logo = field.querySelector('[data-design-logo]');
        ownDrafts.set(field, value ? value.value : (logo && !logo.hidden ? logo.getAttribute('src') : ''));
        field.querySelector('input[name="own[]"]')?.addEventListener('change', () => updateSource(field));
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => fields.forEach(syncDropdown));
    else fields.forEach(syncDropdown);
    document.addEventListener('tenant:discard-approved', () => { dirty = false; });
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    document.addEventListener('submit', (event) => {
        if (event.target !== form && dirty) {
            if (!window.confirm('Ungespeicherte Designwerte verwerfen und diese Aktion ausführen?')) event.preventDefault();
            else dirty = false;
        }
    });
    form.querySelector('[data-design-inherit]')?.addEventListener('click', () => {
        fields.forEach(field => {
            const source = field.querySelector('input[name="own[]"]');
            if (source && !source.disabled) { source.checked = false; updateSource(field); }
        });
        dirty = true;
    });
})();
