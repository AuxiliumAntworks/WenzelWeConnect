(() => {
    'use strict';
    const source = document.getElementById('offer-contact-derivations');
    if (!source) return;
    const data = JSON.parse(source.textContent);
    const template = document.querySelector('[name="template_id"]');
    const defaults = () => data.contactTemplateDefaults?.[template?.value] || {};
    const dailyInput = document.querySelector('[data-daily-order-mail]');
    let dailyTouched = dailyInput?.dataset.explicit === '1';
    const dailyTemplate = () => !!dailyInput && (data.dailyOrderMail?.templates || []).includes(Number(template?.value));
    const dailyActive = () => dailyTemplate() && dailyInput.checked;
    const syncDaily = () => {
        if (!dailyInput) return;
        const visible = dailyTemplate();
        const control = dailyInput.closest('[data-daily-order-mail-control]');
        control.hidden = !visible;
        control.querySelectorAll('input').forEach(input => { input.disabled = !visible; });
        control.querySelector('[data-daily-order-mail-source]').hidden = !dailyActive();
        const automatic = document.querySelector('[data-order-mail-automatic]');
        if (automatic) automatic.hidden = dailyActive();
        const derived = document.querySelector('[data-derived-order-mails]');
        if (derived) derived.hidden = dailyActive();
        const sales = document.querySelector('[data-sales-order-mails]');
        if (sales) {
            sales.hidden = visible;
            sales.querySelectorAll('input').forEach(input => { input.disabled = visible; });
        }
    };
    const explicitDefaults = data.contactDefaultsExplicit !== false;
    const touchedMails = new Map();
    const initialHidden = new Set(data.hiddenOrderMails || []);
    const hiddenMails = new Set(initialHidden);
    const mailControlsEnabled = !!document.querySelector('[name=offer_order_mail_pdf_present]');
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
    const renderMails = (choices, pending) => {
        const box = document.querySelector('[data-derived-order-mails]');
        if (!box) return;
        box.replaceChildren();
        const seen = new Set();
        choices.forEach(choice => {
            const email = String(choice.email || '').trim().toLowerCase();
            if (!email || seen.has(email)) return;
            seen.add(email);
            const item = document.createElement('label');
            item.className = 'w-offer-derived-item wc-check';
            const checkbox = document.createElement('input');
            checkbox.className = 'uk-checkbox'; checkbox.type = 'checkbox';
            checkbox.name = 'offer_order_mail_pdf[]'; checkbox.value = email;
            checkbox.checked = touchedMails.has(email) ? touchedMails.get(email)
                : explicitDefaults ? !hiddenMails.has(email) : (dailyTemplate() ? true : (defaults().dispatcher_mail ?? 1) === 1);
            checkbox.setAttribute('aria-label', choice.label + ' im PDF anzeigen');
            checkbox.addEventListener('change', () => {
                touchedMails.set(email, checkbox.checked);
                if (checkbox.checked) hiddenMails.delete(email); else hiddenMails.add(email);
            });
            const label = document.createElement('span');
            label.className = 'uk-width-expand uk-text-break uk-text-normal'; label.textContent = choice.label;
            const pdf = document.createElement('span'); pdf.className = 'w-small uk-flex-none uk-text-nowrap'; pdf.textContent = 'PDF';
            const seenInput = document.createElement('input');
            seenInput.type = 'hidden'; seenInput.name = 'offer_order_mail_pdf_seen[]'; seenInput.value = email;
            item.append(seenInput, checkbox, label, pdf); box.append(item);
        });
        if (pending || !box.children.length) {
            const item = document.createElement('div'); item.className = 'w-offer-derived-empty';
            item.textContent = pending ? 'Bitte Abteilung für den Disponenten wählen.' : 'Keine Auftragsmail für die gewählten Abteilungen hinterlegt.';
            box.append(item);
        }
    };
    const sync = () => {
        let leads = [], mails = [], mailChoices = [], pending = false;
        inputs.forEach(input => {
            const select = input.closest('[data-offer-contact-choice]')?.querySelector('[data-offer-department]');
            if (select) { select.disabled = !input.checked; select.required = input.checked; }
            if (!input.checked || !input.hasAttribute('data-offer-dispatcher')) return;
            if (select && !select.value) { pending = true; return; }
            const context = select ? data.departments?.[input.value]?.[select.value] : data.legacy?.[input.value];
            leads.push(...(context?.area_leads || [])); mails.push(...(context?.order_mails || []));
            mailChoices.push(...(context?.order_mail_choices || []));
        });
        if (pending) { leads.push('Bitte Abteilung für den Disponenten wählen.'); mails.push('Bitte Abteilung für den Disponenten wählen.'); }
        render('[data-derived-area-leads]', leads, 'Wird aus den gewählten Disponenten und deren Abteilungen ermittelt.');
        if (mailControlsEnabled) renderMails(mailChoices, pending);
        else render('[data-derived-order-mails]', mails, 'Keine Auftragsmail für die gewählten Abteilungen hinterlegt.');
        syncDaily();
    };
    dailyInput?.addEventListener('change', () => { dailyTouched = true; sync(); });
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
            // Nutzerauftrag 26.11.2026: kein sichtbarer Text „Ansprechpartner hinzufügen“; die Rollenüberschrift benennt das Feld,
            // der Labeltext bleibt nur für Screenreader (Rollenname).
            input: search, value, kind: 'contact', label: (group.querySelector('.wc-field__label')?.textContent || 'Ansprechpartner').replace(/\s*\*\s*$/, ''),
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
        // Nutzerauftrag 26.11.2026: Rollenüberschrift in die Kopfzeile der Livesuche, auf Höhe des Kennzeichens „Livesuche“.
        const roleHeading = group.querySelector(':scope > .wc-field__label');
        const pickerLabel = group.querySelector('[data-offer-contact-picker] .wc-company-picker__label');
        if (roleHeading && pickerLabel) pickerLabel.prepend(roleHeading);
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
    document.querySelector('[name=offer_order_mail_pdf_present]')?.form?.addEventListener('reset', () => {
        touchedMails.clear();
        hiddenMails.clear(); initialHidden.forEach(email => hiddenMails.add(email));
        setTimeout(sync, 0);
    });
    const salesInputs = [...document.querySelectorAll('[data-sales-order-mail]')];
    const touchedSales = new Set(salesInputs.filter(input => input.dataset.explicit === '1'));
    salesInputs.forEach(input => input.addEventListener('change', () => touchedSales.add(input)));
    const roleInputs = [...document.querySelectorAll('[name^="offer_contact_pdf["]')];
    const touchedRoles = new Set(explicitDefaults ? roleInputs : []);
    roleInputs.forEach(input => input.addEventListener('change', () => touchedRoles.add(input)));
    template?.addEventListener('change', () => {
        if (dailyInput && !dailyTouched) dailyInput.checked = dailyTemplate() && data.salesOrderMailDefaults?.[template.value] === true;
        roleInputs.forEach(input => {
            const role = input.name.slice('offer_contact_pdf['.length, -1);
            if (!touchedRoles.has(input)) input.checked = (defaults()[role] ?? data.contactPdfBaseRoles?.[role] ?? 1) === 1;
        });
        sync();
        salesInputs.forEach(input => {
            if (!touchedSales.has(input)) input.checked = data.salesOrderMailDefaults?.[template.value] === true;
        });
    });
    template?.form?.addEventListener('reset', () => {
        dailyTouched = dailyInput?.dataset.explicit === '1';
        setTimeout(syncDaily, 0);
        touchedRoles.clear();
        if (explicitDefaults) roleInputs.forEach(input => touchedRoles.add(input));
        touchedSales.clear();
        salesInputs.filter(input => input.dataset.explicit === '1').forEach(input => touchedSales.add(input));
    });
    sync();
})();
