(() => {
    'use strict';
    document.addEventListener('DOMContentLoaded', () => {
        const field = document.getElementById('public_request_document_order_internal_to');
        const error = document.getElementById('document-recipient-error');
        if (!field || !error || field.disabled) return;
        const message = 'Bitte gültige Empfänger-Adressen für Dokumentbestellungen eingeben (mit Komma getrennt, maximal 50).';
        const validate = () => {
            field.setCustomValidity('');
            if (field.value.trim() && (field.value.split(',').length > 50 || field.value.split(',').some(value => !value.trim()))) field.setCustomValidity(message);
            return field.validity.valid;
        };
        const show = text => {
            error.textContent = text;
            error.hidden = !text;
            if (text) field.setAttribute('aria-invalid', 'true');
            else field.removeAttribute('aria-invalid');
        };
        field.addEventListener('input', () => {
            const valid = validate();
            if (valid) show('');
            else if (!error.hidden) show(message);
        });
        field.addEventListener('invalid', event => {
            event.preventDefault();
            show(message);
            const first = Array.from(field.form.elements).find(input => input.willValidate && !input.validity.valid);
            if (first !== field) return;
            field.scrollIntoView({block: 'center'});
            field.focus({preventScroll: true});
        });
        validate();
        if (!error.hidden) {
            const panel = field.closest('[data-mail-template-panel]');
            const tab = panel && document.getElementById(panel.getAttribute('aria-labelledby'));
            if (tab) tab.click();
            const focus = () => {field.scrollIntoView({block: 'center'});field.focus({preventScroll: true});};
            if (document.readyState === 'complete') focus();
            else window.addEventListener('load', () => requestAnimationFrame(focus), {once: true});
        }
    });
})();
