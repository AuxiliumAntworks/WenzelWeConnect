(() => {
    'use strict';
    const source = document.querySelector('[data-freight-text-draft]');
    const form = document.getElementById('customerMatrixForm');
    if (!source || !form) return;
    const draft = JSON.parse(source.textContent);
    const flat = {};
    const flatten = (value, name) => {
        if (value && typeof value === 'object') Object.entries(value).forEach(([key, child]) => flatten(child, `${name}[${key}]`));
        else flat[name] = String(value ?? '');
    };
    Object.entries(draft).forEach(([name, value]) => {
        if (/^(matrix_basis_|offer_line_price$|offer_row_from$|offer_row_until$|offer_row_hint$|freight_type$|edit_status$)/.test(name)) flatten(value, name);
    });
    [...form.elements].forEach(field => {
        if (field.type === 'checkbox' && /^(offer_row_from|offer_row_until)\[/.test(field.name) && Object.keys(draft).length) {
            field.checked = Object.hasOwn(flat, field.name) && field.value === flat[field.name];
        } else if (Object.hasOwn(flat, field.name)) {
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = field.value === flat[field.name];
            else field.value = flat[field.name];
        } else return;
        field.dispatchEvent(new Event('change', {bubbles: true}));
    });
})();
