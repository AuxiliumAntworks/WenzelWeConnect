(() => {
    'use strict';
    document.querySelectorAll('[data-freight-bulkiness]').forEach(section => {
        const rows = section.querySelector('[data-bulkiness-rows]');
        const template = section.querySelector('[data-bulkiness-template]');
        const add = section.querySelector('[data-bulkiness-add]');
        const form = document.getElementById('customerMatrixForm');
        let next = rows.querySelectorAll('[data-bulkiness-row]').length;
        add.addEventListener('click', () => {
            if (rows.children.length >= 100) return;
            const fragment = template.content.cloneNode(true);
            fragment.querySelectorAll('[id], [for], [name], [aria-describedby]').forEach(element => {
                ['id', 'for', 'name', 'aria-describedby'].forEach(attribute => {
                    if (element.hasAttribute(attribute)) element.setAttribute(attribute, element.getAttribute(attribute).replaceAll('__index__', String(next)));
                });
            });
            next++;
            rows.append(fragment);
            rows.lastElementChild.querySelector('input').focus();
            form?.dispatchEvent(new Event('change', {bubbles: true}));
        });
        rows.addEventListener('click', event => {
            const remove = event.target.closest('[data-bulkiness-remove]');
            if (!remove) return;
            const row = remove.closest('[data-bulkiness-row]');
            const focus = row.nextElementSibling?.querySelector('input') || row.previousElementSibling?.querySelector('input') || add;
            row.remove(); focus.focus();
            form?.dispatchEvent(new Event('change', {bubbles: true}));
        });
        const fieldError = field => document.getElementById(field.getAttribute('aria-describedby'));
        const focusFirstError = () => {
            const first = section.querySelector('[aria-invalid="true"]');
            if (!first) return;
            for (let parent = first.parentElement; parent; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
            }
            first.scrollIntoView({block: 'center'});
            first.focus({preventScroll: true});
        };
        let focusPending = false;
        section.addEventListener('invalid', event => {
            const field = event.target;
            const error = fieldError(field);
            if (!error) return;
            event.preventDefault();
            field.setAttribute('aria-invalid', 'true');
            error.hidden = false;
            if (!focusPending) {
                focusPending = true;
                queueMicrotask(() => { focusPending = false; focusFirstError(); });
            }
        }, true);
        const validateText = field => {
            if (field.matches('input[type="text"]')) field.setCustomValidity(field.value.trim() && !/[\x00-\x1f\x7f]/.test(field.value) ? '' : 'Bitte gültigen einzeiligen Freitext eingeben.');
        };
        rows.querySelectorAll('input[type="text"]').forEach(validateText);
        const clearError = event => {
            const field = event.target;
            validateText(field);
            if (!field.matches('input,select') || !field.validity.valid || !field.value.trim()) return;
            field.removeAttribute('aria-invalid');
            const error = fieldError(field);
            if (error) error.hidden = true;
        };
        section.addEventListener('input', clearError);
        section.addEventListener('change', clearError);
        if (section.querySelector('[aria-invalid="true"]')) focusFirstError();
        // Restore the complete edited matrix after a rejected save, keeping the current
        // CSRF token and revision. The saved competing values are shown in the alert.
        const draft = JSON.parse(section.querySelector('[data-bulkiness-draft]').textContent);
        const flat = {};
        function flatten(value, name) {
            if (value && typeof value === 'object') Object.entries(value).forEach(([key, child]) => flatten(child, name + '[' + key + ']'));
            else flat[name] = String(value ?? '');
        }
        Object.entries(draft).forEach(([name, value]) => {
            if (/^(matrix_basis_|offer_line_price$|offer_row_from$|freight_type$|edit_status$)/.test(name)) flatten(value, name);
        });
        if (form) [...form.elements].forEach(field => {
            if (!Object.hasOwn(flat, field.name)) return;
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = field.value === flat[field.name];
            else field.value = flat[field.name];
            field.dispatchEvent(new Event('change', {bubbles: true}));
        });
    });
})();
