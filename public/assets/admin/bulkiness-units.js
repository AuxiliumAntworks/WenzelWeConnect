(() => {
    'use strict';
    document.querySelectorAll('[data-bulkiness-unit-form]').forEach(form => {
        const field = form.querySelector('[name="name"]');
        const error = form.querySelector('[data-unit-error]');
        const focus = () => {
            field.closest('details')?.setAttribute('open', '');
            field.scrollIntoView({block: 'center'});
            field.focus({preventScroll: true});
        };
        const message = () => !field.value.trim() ? 'Bitte eine Einheit eingeben.'
            : /[\x00-\x1f\x7f<>]/u.test(field.value) ? 'Bitte eine Einheit ohne HTML oder Zeilenumbrüche eingeben.'
            : !field.validity.valid ? 'Bitte eine Einheit mit höchstens 30 Zeichen eingeben.' : '';
        const show = text => {
            field.setAttribute('aria-invalid', 'true');
            error.textContent = text;
            error.hidden = false;
        };
        field.addEventListener('invalid', event => {
            event.preventDefault();
            show(message());
            focus();
        });
        form.addEventListener('submit', event => {
            const text = message();
            if (!text) return;
            event.preventDefault();
            show(text);
            focus();
        });
        field.addEventListener('input', () => {
            if (message()) return;
            field.removeAttribute('aria-invalid');
            error.hidden = true;
            error.textContent = '';
        });
        if (field.getAttribute('aria-invalid') === 'true') focus();
    });
})();
