(() => {
    'use strict';
    const start = () => document.querySelectorAll('[data-matrix-spacing]').forEach(host => {
        const value = host.querySelector('[data-design-compound]');
        const rows = host.querySelector('[data-matrix-spacing-rows]');
        const add = host.querySelector('[data-matrix-spacing-add]');
        const empty = host.querySelector('[data-matrix-spacing-empty]');
        const form = host.closest('form');
        let sequence = 100;
        const rowList = () => Array.from(rows.querySelectorAll('[data-matrix-spacing-row]'));
        const current = () => rowList().map(row => Object.fromEntries(Array.from(row.querySelectorAll('[data-tier-field]')).map(input => [input.dataset.tierField, input.value])));
        const sync = () => { value.value = JSON.stringify(current()); };
        const setError = (input, message) => {
            const error = document.getElementById(input.getAttribute('aria-describedby'));
            error.textContent = message; error.hidden = !message;
            if (message) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
        };
        const validate = () => {
            const seen = new Set(); let valid = true;
            rowList().forEach(row => {
                const from = row.querySelector('[data-tier-field="from_rows"]');
                const padding = row.querySelector('[data-tier-field="padding_mm"]');
                const number = from.value.trim(), mm = padding.value.trim().replace(',', '.');
                let error = !/^[0-9]+$/.test(number) || Number(number) < 1 || Number(number) > 1000000
                    ? 'Bitte eine ganze Zeilenanzahl von 1 bis 1000000 eingeben.'
                    : seen.has(Number(number)) ? 'Diese Zeilenanzahl ist bereits als Staffelgrenze vorhanden.' : '';
                setError(from, error); if (error) valid = false; else seen.add(Number(number));
                error = !/^(?:[0-9]+(?:\.[0-9]{1,2})?|\.[0-9]{1,2})$/.test(mm) || Number(mm) > 10
                    ? 'Bitte einen Abstand von 0 bis 10 mm mit höchstens zwei Nachkommastellen eingeben.' : '';
                setError(padding, error); if (error) valid = false;
            });
            return valid;
        };
        const focusError = () => {
            const first = host.querySelector('[aria-invalid="true"]');
            if (!first) return;
            for (let parent = first.parentElement; parent; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
            }
            first.scrollIntoView({block: 'center'}); first.focus({preventScroll: true});
        };
        const controls = () => {
            host.querySelectorAll('[data-tier-field],[data-matrix-spacing-remove]').forEach(input => { input.disabled = value.disabled; });
            add.disabled = value.disabled || rowList().length >= 100;
            empty.hidden = rowList().length !== 0;
            rowList().forEach((row, index) => row.querySelector('[data-matrix-spacing-remove]').setAttribute('aria-label', 'Staffel ' + (index + 1) + ' entfernen'));
        };
        const makeRow = (data) => {
            const row = document.createElement('div'); row.className = 'wc-stack wc-stack--vertical'; row.setAttribute('data-matrix-spacing-row', '');
            const grid = document.createElement('div'); grid.className = 'wc-form-grid'; row.append(grid);
            Object.entries({from_rows: 'Ab Datenzeilen', padding_mm: 'Zeilenabstand (mm)'}).forEach(([key, labelText]) => {
                const id = 'matrix-spacing-' + (++sequence) + '-' + key;
                const label = document.createElement('label'); label.className = 'wc-field'; label.htmlFor = id;
                const title = document.createElement('span'); title.className = 'wc-field__label'; title.textContent = labelText; title.id = id + '-label';
                const input = document.createElement('input'); input.className = 'wc-input'; input.id = id; input.type = 'text'; input.inputMode = key === 'from_rows' ? 'numeric' : 'decimal'; input.required = true; input.dataset.tierField = key;
                input.value = data && ['string', 'number'].includes(typeof data[key]) ? String(data[key]) : '';
                const error = document.createElement('span'); error.className = 'wc-field__error'; error.id = id + '-error'; error.hidden = true; input.setAttribute('aria-describedby', error.id); input.setAttribute('aria-labelledby', title.id);
                label.append(title, input, error); grid.append(label);
            });
            const actions = document.createElement('div'); actions.className = 'wc-actions';
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'wc-button wc-button--secondary'; remove.textContent = 'Staffel entfernen'; remove.setAttribute('data-matrix-spacing-remove', '');
            actions.append(remove); row.append(actions); rows.append(row); return row;
        };
        value.addEventListener('change', () => {
            let data;
            try { data = JSON.parse(value.value); } catch (_) { return; }
            if (!Array.isArray(data) || data.length > 100) return;
            rows.replaceChildren(); data.forEach(makeRow); controls();
            if (host.dataset.validateSubmitted === '1') { validate(); focusError(); }
        });
        host.addEventListener('input', event => {
            if (!event.target.matches('[data-tier-field]')) return;
            sync();
            if (host.querySelector('[aria-invalid="true"]')) validate();
        });
        host.addEventListener('click', event => {
            const remove = event.target.closest('[data-matrix-spacing-remove]');
            if (!remove || value.disabled) return;
            const row = remove.closest('[data-matrix-spacing-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove(); sync(); controls();
            if (host.querySelector('[aria-invalid="true"]')) validate();
            (next?.querySelector('[data-tier-field]') || add).focus();
        });
        add.addEventListener('click', () => {
            if (value.disabled || rowList().length >= 100) return;
            const row = makeRow({}); sync(); controls(); row.querySelector('input').focus();
        });
        form.addEventListener('submit', event => {
            if (value.disabled) return;
            sync();
            if (!validate()) { event.preventDefault(); event.stopImmediatePropagation(); focusError(); }
        }, true);
        controls();
        if (host.querySelector('[aria-invalid="true"]')) { host.dataset.validateSubmitted = '1'; focusError(); }
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
