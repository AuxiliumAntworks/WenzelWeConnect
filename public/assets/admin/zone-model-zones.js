(() => {
    'use strict';
    // Nutzerauftrag 09.11.2026: zone model zones – add/remove PLZ rows, confirmations, required-field marking.
    const PLZ = /^[0-9A-Za-z](?:[0-9A-Za-z \-]{0,18}[0-9A-Za-z])?$/u;
    let counter = 0;

    const message = field => {
        const value = field.value.trim();
        const name = field.name;
        if (name === 'zone_number') return /^[1-9][0-9]{0,3}$/.test(value) ? '' : 'Bitte eine Zonennummer von 1 bis 9999 eingeben.';
        if (name === 'zone_name') return value ? '' : 'Bitte einen Zonennamen eingeben.';
        if (name === 'sort_order') return value === '' || /^[0-9]{1,6}$/.test(value) ? '' : 'Bitte eine Sortierung von 0 bis 999999 eingeben.';
        const kind = field.dataset.rangeField;
        if (kind !== 'plz_from' && kind !== 'plz_to') return '';
        const row = field.closest('[data-range-row]');
        const cells = [...row.querySelectorAll('[data-range-field]')];
        const empty = row.dataset.rangeId === '0' && cells.every(input => input.value.trim() === '');
        if (empty) return '';
        if (!value) return kind === 'plz_from' ? 'Bitte „PLZ von“ eingeben.' : 'Bitte „PLZ bis“ eingeben.';
        return PLZ.test(value) ? '' : 'Nur Ziffern, Buchstaben, Leerzeichen und Bindestrich (höchstens 20 Zeichen).';
    };
    const output = field => document.getElementById(field.getAttribute('aria-describedby') || '');
    const show = (field, text) => {
        field.setAttribute('aria-invalid', 'true');
        const target = output(field);
        if (!target) return;
        target.textContent = text;
        target.className = 'wc-field__error';
        target.hidden = false;
    };
    const clear = field => {
        field.removeAttribute('aria-invalid');
        const target = output(field);
        if (!target) return;
        const help = target.dataset.help || '';
        target.textContent = help;
        target.className = help ? 'wc-field__help' : 'wc-field__error';
        target.hidden = !help;
    };
    const focus = field => {
        field.closest('details')?.setAttribute('open', '');
        field.scrollIntoView({block: 'center'});
        field.focus({preventScroll: true});
    };
    const validate = form => {
        let first = null;
        form.querySelectorAll('input[name]:not([type="hidden"])').forEach(field => {
            const text = message(field);
            if (text) { show(field, text); first = first || field; } else if (field.getAttribute('aria-invalid') === 'true' && !field.dataset.serverError) { clear(field); }
        });
        return first;
    };

    document.querySelectorAll('[data-zone-form]').forEach(form => {
        const rows = form.querySelector('[data-range-rows]');
        const template = form.querySelector('[data-range-template]');
        form.querySelectorAll('[aria-invalid="true"]').forEach(field => { field.dataset.serverError = '1'; });
        form.addEventListener('input', event => {
            const field = event.target;
            if (!(field instanceof HTMLInputElement)) return;
            delete field.dataset.serverError;
            const row = field.closest('[data-range-row]');
            const related = row ? [...row.querySelectorAll('[data-range-field]')] : [field];
            related.forEach(input => { if (input.getAttribute('aria-invalid') === 'true' && !message(input)) { delete input.dataset.serverError; clear(input); } });
        });
        form.addEventListener('submit', event => {
            if (event.submitter && event.submitter.hasAttribute('formnovalidate')) return;
            const first = validate(form);
            if (!first) return;
            event.preventDefault();
            focus(first);
        });
        form.addEventListener('invalid', event => {
            event.preventDefault();
            const field = event.target;
            show(field, message(field) || 'Bitte Eingabe prüfen.');
        }, true);
        form.querySelector('[data-range-add]')?.addEventListener('click', () => {
            const key = 'n' + Date.now().toString(36) + (counter++);
            const holder = document.createElement('tbody');
            holder.innerHTML = template.innerHTML.replaceAll('__KEY__', key);
            const row = holder.querySelector('[data-range-row]');
            rows.append(row);
            row.querySelector('[data-range-field]').focus();
        });
        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-range-remove]');
            if (!button) return;
            const row = button.closest('[data-range-row]');
            const id = row.dataset.rangeId || '0';
            const from = row.querySelector('[data-range-field="plz_from"]')?.value.trim() || '';
            const to = row.querySelector('[data-range-field="plz_to"]')?.value.trim() || '';
            if (id !== '0') {
                if (!window.confirm('PLZ-Bereich ' + [from, to].filter(Boolean).join('-') + ' entfernen? Er wird beim Speichern der Zone gelöscht.')) return;
                const marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = 'deleted_range_ids[]';
                marker.value = id;
                form.append(marker);
            }
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next?.querySelector('[data-range-field]') || form.querySelector('[data-range-add]'))?.focus();
        });
        const first = form.querySelector('[aria-invalid="true"]');
        if (first) focus(first);
        else if (form.querySelector('[data-zone-form-error]')) form.closest('details')?.setAttribute('open', '');
    });
    document.querySelectorAll('[data-zone-delete-form]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.dataset.confirm || 'Zone löschen?')) event.preventDefault();
        });
    });
    document.querySelectorAll('[data-zone-add]').forEach(link => {
        link.addEventListener('click', event => {
            const target = document.getElementById('zone-new');
            if (!target) return;
            event.preventDefault();
            target.setAttribute('open', '');
            target.scrollIntoView({block: 'start'});
            target.querySelector('input[name="zone_name"]')?.focus({preventScroll: true});
        });
    });
})();
