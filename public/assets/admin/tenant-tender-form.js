(function () {
    'use strict';
    const form = document.querySelector('[data-tenant-tender-form]');
    if (!form) return;
    const customer = form.querySelector('[name="customer_id"]');
    const companyInput = document.getElementById('tenant-tender-customer-search');
    const companyRoot = form.querySelector('[data-tenant-tender-picker]');
    const personRoot = form.querySelector('[data-tenant-tender-contacts]');
    const personInput = personRoot.querySelector('input:not([type="hidden"])');
    const primary = personRoot.querySelector('[name="customer_contact_id"]');
    const selected = personRoot.querySelector('[data-tender-selected-contacts]');
    const multiple = personRoot.dataset.multiple === '1';
    let contacts = JSON.parse(personRoot.dataset.initial);
    const submissionType = form.querySelector('[data-tender-submission-type]');
    const submissionEmail = form.querySelector('[name="submission_email"]');
    let emailPicker, emailSelection;
    if (submissionEmail) {
        emailSelection = document.createElement('input'); emailSelection.type = 'hidden';
        emailSelection.dataset.companyPickerHint = '';
        submissionEmail.after(emailSelection);
        emailPicker = WenzelCompanyPicker.mount({input: submissionEmail, value: emailSelection, kind: 'contact', minLength: 0, requireSelection: false,
            search: async query => contacts.filter(item => item.email && (!item.status || item.status === 'active') && [item.name, item.email].join(' ').toLocaleLowerCase('de').includes(query.toLocaleLowerCase('de')))
                .map(item => ({id: item.id, name: item.email, subline: item.name}))
        });
        emailPicker.clear.setAttribute('aria-label', 'E-Mail-Adresse entfernen');
    }
    const node = (tag, cls, text) => {
        const el = document.createElement(tag); el.className = cls;
        if (text != null) el.textContent = text;
        return el;
    };
    const openAction = (href, label) => {
        const a = node('a', 'w-offer-selected-card__action', '→');
        a.href = href; a.target = '_blank'; a.rel = 'noopener'; a.setAttribute('aria-label', label); return a;
    };
    function renderContacts() {
        primary.value = contacts[0]?.id || '0'; selected.replaceChildren();
        if (emailPicker) { emailSelection.value = ''; emailPicker.refresh(); emailPicker.root.querySelector('[role="status"]').textContent = ''; }
        contacts.forEach(item => {
            const card = node('div', 'wc-company-picker__selected');
            const copy = node('span', 'wc-company-picker__copy');
            copy.append(node('strong', '', item.name), node('span', '', item.subline || 'Ansprechpartner ausgewählt'));
            const mark = node('span', 'wc-company-picker__mark'); mark.setAttribute('uk-icon', 'user');
            const remove = node('button', 'w-offer-selected-card__action', '×');
            remove.type = 'button'; remove.setAttribute('aria-label', item.name + ' entfernen');
            remove.addEventListener('click', () => { contacts = contacts.filter(row => row.id != item.id); renderContacts(); personInput.focus(); });
            card.append(mark, copy, openAction('/system/customers/show?id=' + encodeURIComponent(customer.value) + '#customer-tab-panel-contacts', 'Ansprechpartner beim Unternehmen öffnen'), remove);
            if (multiple) { const hidden = node('input', ''); hidden.type = 'hidden'; hidden.name = 'customer_contact_ids[]'; hidden.value = item.id; card.append(hidden); }
            selected.append(card);
        });
    }
    async function lookup(path, query, signal) {
        const params = new URLSearchParams({tenant: form.dataset.tenant, customer_id: customer.value || '0', q: query});
        const response = await fetch('/system/tenders/' + path + '?' + params, {signal, headers: {Accept: 'application/json'}});
        if (!response.ok) throw new Error('Auswahl konnte nicht geladen werden.');
        return (await response.json()).items || [];
    }
    companyInput.removeAttribute('name'); personInput.removeAttribute('name');
    const companyInitial = JSON.parse(companyRoot.dataset.initial);
    companyInput.value = companyInitial?.name || '';
    const companyPicker = WenzelCompanyPicker.mount({input: companyInput, value: customer, label: 'Unternehmen *', initial: companyInitial,
        search: (query, signal) => lookup('customer-search', query, signal), onSelect: () => companyLink()
    });
    function companyLink() {
        if (Number(customer.value)) companyPicker.selected.lastElementChild?.textContent === '✓' && companyPicker.selected.lastElementChild.remove();
        if (Number(customer.value)) companyPicker.selected.append(openAction('/system/customers/show?id=' + encodeURIComponent(customer.value), 'Unternehmen öffnen'));
    }
    companyLink();
    const scratch = document.createElement('input'); scratch.type = 'hidden'; personRoot.append(scratch);
    const contactPicker = WenzelCompanyPicker.mount({input: personInput, value: scratch, kind: 'contact', minLength: 0, requireSelection: false,
        search: async (query, signal) => Number(customer.value) ? (await lookup('contact-search', query, signal)).filter(item => !contacts.some(row => row.id == item.id)) : [],
        onSelect: item => {
            contacts = multiple ? [...contacts, item] : [item]; renderContacts();
            scratch.value = ''; personInput.value = ''; contactPicker.refresh();
        }
    });
    contactPicker.root.querySelector('[role="status"]').before(selected);
    renderContacts();
    const processorRoot = form.querySelector('[data-tender-processor]');
    const processorInput = processorRoot.querySelector('input:not([type="hidden"])');
    const processorValue = processorRoot.querySelector('[name="processor_contact_id"]');
    const processorInitial = JSON.parse(processorRoot.dataset.initial);
    processorInput.removeAttribute('name'); processorInput.value = Number(processorInitial.id) ? processorInitial.name : '';
    WenzelCompanyPicker.mount({input: processorInput, value: processorValue, kind: 'contact', label: 'Innendienst', minLength: 0, emptyValue: '0', initial: Number(processorInitial.id) ? processorInitial : null,
        search: (query, signal) => lookup('processor-search', query, signal)
    });
    const portal = form.querySelector('[data-tender-portal-select]');
    const portalHelp = form.querySelector('[data-tender-portal-help]');
    const url = form.querySelector('[name="tender_link"]');
    let portalRequest, portalVersion = 0, portalLoading = false, portalFailed = false;
    function portalMode(changed = false) {
        if (!portal) return;
        const active = !submissionType || !['mail', 'other'].includes(submissionType.value);
        const panel = form.querySelector('[data-tender-portal-fields]');
        if (panel) {
            panel.hidden = !active;
            panel.querySelectorAll('input,select').forEach(input => { input.disabled = !active; });
        }
        const linked = Number(portal.value) > 0;
        form.querySelectorAll('[data-tender-manual-input]').forEach(input => {
            input.closest('.wc-field').hidden = linked; input.disabled = !active || linked;
        });
        form.querySelectorAll('[data-tender-manual-portal]').forEach(root => {
            root.hidden = linked; root.querySelectorAll('input').forEach(input => { input.disabled = !active || linked; });
        });
        if (changed && linked && !url.value) url.value = portal.selectedOptions[0]?.dataset.url || '';
        if (changed && !linked) {
            form.querySelector('[name="portal_username"]').value = '';
            form.querySelector('[name="portal_password"]').value = '';
            const clear = form.querySelector('[name="clear_portal_password"]'); if (clear) clear.checked = true;
        }
    }
    function submissionMode() {
        const mail = submissionType?.value === 'mail';
        const field = form.querySelector('[data-tender-mail-field]');
        if (field) { field.hidden = !mail; emailSelection.disabled = !mail; emailPicker.sync(); }
        portalMode();
    }
    submissionType?.addEventListener('change', submissionMode);
    portal?.addEventListener('change', () => portalMode(true)); submissionMode();
    customer.addEventListener('change', async () => {
        if (submissionEmail) submissionEmail.value = '';
        contacts = []; renderContacts(); scratch.value = ''; personInput.value = ''; contactPicker.refresh();
        if (!portal) return;
        portalRequest?.abort(); const version = ++portalVersion;
        portal.replaceChildren(new Option('Portal manuell erfassen', '0')); url.value = '';
        portalMode(true); portalFailed = false; portalLoading = false;
        if (!Number(customer.value)) { portalHelp.textContent = 'Zuerst ein Unternehmen auswählen.'; return; }
        portalLoading = true; portal.disabled = true; portalHelp.textContent = 'Portale des Unternehmens werden geladen …';
        portalRequest = new AbortController();
        try {
            const items = await lookup('portal-options', '', portalRequest.signal);
            if (version !== portalVersion) return;
            items.forEach(item => { if (!Number(item.is_active)) return; const option = new Option(item.name, item.id); option.dataset.url = item.url; portal.append(option); });
            portalHelp.textContent = items.some(item => Number(item.is_active)) ? 'Vorhandenes Portal auswählen oder neue Portaldaten eingeben.' : 'Kein aktives Portal vorhanden. Neue Portaldaten werden beim Speichern dem Unternehmen und der Ausschreibung zugeordnet.';
        } catch (error) {
            if (version !== portalVersion || error.name === 'AbortError') return;
            portalFailed = true; portalHelp.textContent = 'Portale konnten nicht geladen werden. Unternehmen bitte erneut auswählen.';
        } finally { if (version === portalVersion) { portalLoading = false; portalMode(); } }
    });
    form.addEventListener('submit', event => {
        companyInput.setCustomValidity(Number(customer.value) > 0 ? '' : 'Bitte ein Unternehmen aus der Trefferliste wählen.');
        personInput.setCustomValidity(personInput.value.trim() ? 'Bitte den Ansprechpartner aus der Trefferliste auswählen oder den Suchtext entfernen.' : '');
        if ((!submissionType || !['mail', 'other'].includes(submissionType.value)) && (portalLoading || portalFailed)) { event.preventDefault(); portalHelp.scrollIntoView({block: 'center'}); return; }
        if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); }
    });
})();
