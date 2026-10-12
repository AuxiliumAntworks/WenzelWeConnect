(() => {
    'use strict';
    const source = document.getElementById('offer-contact-derivations');
    if (!source) return;
    const data = JSON.parse(source.textContent);
    const inputs = [...document.querySelectorAll('[data-offer-contact-role]')];
    const render = (selector, values, empty) => {
        const box = document.querySelector(selector);
        if (!box) return;
        box.replaceChildren();
        [...new Set(values)].forEach(value => {
            const item = document.createElement('div');
            item.className = 'w-offer-derived-item'; item.textContent = value; box.append(item);
        });
        if (!box.children.length) {
            const item = document.createElement('div');
            item.className = 'w-offer-derived-empty'; item.textContent = empty; box.append(item);
        }
    };
    const sync = () => {
        let leads = [], mails = [], pending = false;
        inputs.forEach(input => {
            const select = input.closest('[data-offer-contact-choice]')?.querySelector('[data-offer-department]');
            if (select) { select.disabled = !input.checked; select.required = input.checked; }
            if (!input.checked || !input.hasAttribute('data-offer-dispatcher')) return;
            if (select && !select.value) { pending = true; return; }
            const context = select ? data.departments?.[input.value]?.[select.value] : data.legacy?.[input.value];
            leads.push(...(context?.area_leads || [])); mails.push(...(context?.order_mails || []));
        });
        if (pending) { leads.push('Bitte Abteilung für den Disponenten wählen.'); mails.push('Bitte Abteilung für den Disponenten wählen.'); }
        render('[data-derived-area-leads]', leads, 'Wird aus den gewählten Disponenten und deren Abteilungen ermittelt.');
        render('[data-derived-order-mails]', mails, 'Keine Auftragsmail für die gewählten Abteilungen hinterlegt.');
    };
    inputs.forEach(input => input.addEventListener('change', sync));
    document.querySelectorAll('[data-offer-department]').forEach(select => select.addEventListener('change', sync));
    // Keep already-open forms usable while assets are uploaded before the view.
    document.querySelectorAll('.w-offer-contact-card [data-offer-contact-search]').forEach(search => search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        search.closest('.w-offer-contact-card').querySelectorAll('[data-offer-contact-choice]').forEach(choice => {
            choice.hidden = !!query && !choice.dataset.search.toLocaleLowerCase().includes(query) && !choice.querySelector('[data-offer-contact-role]').checked;
        });
    }));
    // The original checkboxes remain the form source of truth, including locked roles.
    // The common picker only adds/removes a choice; departments and PDF derivations
    // continue to use the existing inputs and change events.
    document.querySelectorAll('[data-offer-contact-group]').forEach(group => {
        if (!window.WenzelCompanyPicker) return;
        const search = group.querySelector('[data-offer-contact-search]');
        const value = group.querySelector('[data-offer-contact-value]');
        const choices = [...group.querySelectorAll('[data-offer-contact-choice]')];
        const entries = choices.map(choice => ({
            choice,
            input: choice.querySelector('[data-offer-contact-role]'),
            name: choice.querySelector('[data-offer-contact-name]').textContent,
            subline: choice.querySelector('[data-offer-contact-meta]').textContent,
            search: choice.dataset.search.toLocaleLowerCase('de')
        }));
        const refresh = () => {
            entries.forEach(entry => {
                entry.choice.hidden = !entry.input.checked;
                entry.input.hidden = true;
                const remove = entry.choice.querySelector('[data-offer-contact-remove]');
                remove.hidden = entry.input.disabled;
                remove.disabled = entry.input.disabled;
                const mark = entry.choice.querySelector('[data-offer-contact-mark]');
                mark.hidden = false;
                mark.textContent = window.WenzelCompanyPicker.initials(entry.name);
            });
            group.querySelector('[data-offer-contact-empty]').hidden = entries.some(entry => entry.input.checked) || entries.length === 0;
        };
        const picker = window.WenzelCompanyPicker.mount({
            input: search, value, kind: 'contact', label: 'Ansprechpartner hinzufügen',
            minLength: 0, requireSelection: false,
            search: async query => entries.filter(entry => !entry.input.checked && !entry.input.disabled && entry.search.includes(query.toLocaleLowerCase('de')))
                .map(entry => ({id: entry.input.value, name: entry.name, subline: entry.subline})),
            onSelect: item => {
                const entry = entries.find(entry => entry.input.value === String(item.id));
                if (!entry || entry.input.disabled) return;
                entry.input.checked = true;
                entry.input.dispatchEvent(new Event('change', {bubbles: true}));
                // Keep the search ready for another person; selected cards stay below.
                value.value = ''; search.value = '';
                picker.refresh();
            }
        });
        search.placeholder = 'Name, E-Mail oder Telefon …';
        group.querySelector('[data-offer-contact-picker]').hidden = false;
        entries.forEach(entry => {
            entry.input.addEventListener('change', refresh);
            entry.choice.querySelector('[data-offer-contact-remove]').addEventListener('click', () => {
                if (entry.input.disabled) return;
                entry.input.checked = false;
                entry.input.dispatchEvent(new Event('change', {bubbles: true}));
                picker.refresh(); search.focus();
            });
        });
        document.getElementById('offer-customer-select')?.addEventListener('change', () => {
            // Existing customer defaults update checkbox properties without events.
            queueMicrotask(() => { refresh(); picker.refresh(); sync(); });
        });
        search.form?.addEventListener('reset', () => setTimeout(() => { refresh(); sync(); }, 0));
        refresh();
    });
    sync();
})();
