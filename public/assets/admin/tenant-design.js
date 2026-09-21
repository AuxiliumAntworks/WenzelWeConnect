(() => {
    'use strict';
    const form = document.querySelector('[data-design-dirty]');
    if (!form) return;
    let dirty = false;
    document.addEventListener('tenant:discard-approved', () => { dirty = false; });
    form.addEventListener('input', (event) => {
        dirty = true;
        const input = event.target;
        if (input.name?.startsWith('values[') || input.name === 'logo') {
            const checkbox = input.closest('.tenant-design-field')?.querySelector('input[name="own[]"]');
            if (checkbox) checkbox.checked = true;
        }
    });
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
        form.querySelectorAll('input[name="own[]"]').forEach(input => { input.checked = false; });
        form.querySelector('input[name="logo"]').value = '';
        form.querySelector('input[name="remove_logo"]').checked = false;
        dirty = true;
    });
})();
