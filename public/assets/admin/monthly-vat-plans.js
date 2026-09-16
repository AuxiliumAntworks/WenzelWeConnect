(() => {
    'use strict';
    document.querySelectorAll('[data-vat-plans]').forEach(root => {
        const list = root.querySelector('[data-vat-plan-list]');
        const template = root.querySelector('[data-vat-plan-template]');
        let nextIndex = list.querySelectorAll('[data-vat-plan]').length;
        const update = () => {
            const assigned = new Set();
            const labels = new Map();
            list.querySelectorAll('[data-vat-plan-country]').forEach(input => {
                labels.set(input.value, input.dataset.countryLabel);
                if (input.checked) assigned.add(input.value);
            });
            list.querySelectorAll('[data-vat-plan]').forEach(row => {
                const summary = row.querySelector('[data-vat-selected-countries]');
                if (summary) summary.textContent = Array.from(row.querySelectorAll('[data-vat-plan-country]:checked'), el => el.value).join(', ') || 'Noch keine Länder';
            });
            // Template retains the full EU list even if all explicit plans were removed.
            template.content.querySelectorAll('[data-vat-plan-country]').forEach(input => labels.set(input.value, input.dataset.countryLabel));
            const remaining = Array.from(labels).filter(([code]) => !assigned.has(code)).map(([, label]) => label);
            root.querySelector('[data-vat-rest-countries]').textContent = remaining.join(', ') || 'Keine Länder – alle EU-Länder sind eigenen Prüfplänen zugeordnet.';
        };
        root.querySelector('[data-vat-add-plan]').addEventListener('click', () => {
            const holder = document.createElement('template');
            holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
            list.append(holder.content.cloneNode(true));
            list.lastElementChild.querySelector('input[name$="[name]"]').focus();
            update();
        });
        list.addEventListener('click', event => {
            const button = event.target.closest('[data-vat-remove-plan]');
            if (button) { button.closest('[data-vat-plan]').remove(); update(); }
        });
        list.addEventListener('change', update);
        update();
    });
})();
