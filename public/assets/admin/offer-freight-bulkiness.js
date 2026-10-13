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
            fragment.querySelectorAll('[id], [for], [name]').forEach(element => {
                ['id', 'for', 'name'].forEach(attribute => {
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
