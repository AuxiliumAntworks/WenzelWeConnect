document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const form = document.querySelector('[data-freight-ai-import]');
    if (!form || form.dataset.freightValidationReady) return;
    const picker = form.querySelector('[name="freight_ai_file"]');
    const recognise = form.querySelector('[name="freight_ai_action"]');
    if (!picker || !recognise) return;
    form.dataset.freightValidationReady = '1';
    // Validate before the form's replacement confirmation and before any upload/provider request.
    const requiredMessages = JSON.parse(form.dataset.freightRequiredMessages || '{}');
    const summary = form.querySelector('[data-freight-import-summary]');
    const controls = new Map();
    const errors = new Map();
    Object.keys(requiredMessages).forEach(name => {
        const field = form.elements.namedItem(name);
        const error = form.querySelector(`[data-freight-field-error="${name}"]`);
        if (!field || !error) return;
        const visible = form.querySelector(`[data-country-for="${name}"]`) || field.closest('.w-country-combobox')?.querySelector('.w-country-combobox-input') || field;
        controls.set(name, {field, visible, error});
        if (!error.hidden) errors.set(name, error.textContent);
    });
    function showError(name, text) {
        const entry = controls.get(name);
        if (!entry) return;
        const {visible, error} = entry;
        error.textContent = text;
        error.hidden = !text;
        const described = new Set((visible.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        if (text) {
            errors.set(name, text);
            visible.setAttribute('aria-invalid', 'true');
            described.add(error.id);
        } else {
            errors.delete(name);
            visible.removeAttribute('aria-invalid');
            described.delete(error.id);
        }
        if (described.size) visible.setAttribute('aria-describedby', [...described].join(' '));
        else visible.removeAttribute('aria-describedby');
    }
    function missing(name, ai) {
        const {field, visible} = controls.get(name);
        if (name === 'excel_matrix_data' && ai && picker.files.length) return '';
        // Zonenangaben gelten nur für „Mit KI erkennen“ im neuen Importablauf.
        if (name === 'matrix_import_zone_kind' && !ai) return '';
        const value = field.value.trim();
        const allowed = {freight_type: ['piece_goods', 'ltl', 'ftl'], matrix_import_price_basis: ['FP', 'VP', 'PP', 'GW'], matrix_import_zone_kind: ['postal', 'text', 'none']};
        if (!value || (name === 'freight_destination_country' && (!visible.value.trim() || visible.validity.customError)) || (allowed[name] && !allowed[name].includes(value))
            || (['freight_sender_country', 'freight_destination_country'].includes(name) && !/^[A-Z]{2}$/.test(value))) return requiredMessages[name];
        return '';
    }
    function focusError() {
        const first = [...controls].find(([name]) => errors.has(name))?.[1];
        if (!first) return;
        form.closest('details').open = true;
        const target = first.visible.type === 'hidden' ? first.error : first.visible;
        target.scrollIntoView({block: 'center', behavior: 'auto'});
        target.focus({preventScroll: true});
    }
    if (controls.size && summary) {
        form.noValidate = true;
        for (const [name, {field, visible}] of controls) {
            if (errors.has(name)) showError(name, errors.get(name));
            for (const target of new Set([field, visible])) for (const type of ['input', 'change']) target.addEventListener(type, () => {
                if (errors.has(name)) showError(name, missing(name, !!picker.files.length));
                summary.hidden = !errors.size;
            });
        }
        picker.addEventListener('change', () => {
            if (errors.has('excel_matrix_data')) showError('excel_matrix_data', missing('excel_matrix_data', true));
            summary.hidden = !errors.size;
        });
        form.addEventListener('submit', event => {
            if (event.defaultPrevented || form.getAttribute('aria-busy') === 'true') return;
            const ai = event.submitter === recognise;
            for (const name of controls.keys()) showError(name, missing(name, ai));
            summary.hidden = !errors.size;
            if (errors.size) {
                event.preventDefault();
                event.stopImmediatePropagation();
                focusError();
                return;
            }
            // Preserve native checks for optional numeric fields as well.
            if (!ai && !form.reportValidity()) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
        if (errors.size) focusError();
    }

});
