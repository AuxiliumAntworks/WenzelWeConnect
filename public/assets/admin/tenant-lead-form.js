(function () {
    'use strict';
    const form = document.querySelector('[data-tenant-lead-form]');
    if (!form) return;
    const customer = document.getElementById('tenant-lead-customer');
    const companyRoot = form.querySelector('[data-tenant-lead-picker]');
    if (companyRoot) {
        const input = document.getElementById('tenant-lead-customer-search');
        input.removeAttribute('name');
        WenzelCompanyPicker.mount({input, value: customer, label: 'Unternehmen *', initial: JSON.parse(companyRoot.dataset.initial),
            search: async (query, signal) => {
                const params = new URLSearchParams({tenant: form.dataset.tenant, q: query});
                const response = await fetch('/system/tenant-leads/customer-search?' + params, {signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Unternehmen konnten nicht geladen werden.');
                return (await response.json()).items || [];
            }
        });
        form.addEventListener('submit', event => {
            input.setCustomValidity(customer.value && customer.value !== '0' ? '' : 'Bitte ein Unternehmen aus der Trefferliste wählen.');
            if (!input.checkValidity()) { event.preventDefault(); input.reportValidity(); }
        });
    }
    const pickers = {};
    form.querySelectorAll('[data-tenant-lead-person]').forEach(root => {
        const input = root.querySelector('input:not([type="hidden"])');
        const value = root.querySelector('input[type="hidden"]');
        const kind = root.dataset.tenantLeadPerson;
        const initial = JSON.parse(root.dataset.initial);
        input.removeAttribute('name');
        input.value = initial?.name || '';
        input.required = kind === 'responsible';
        const picker = WenzelCompanyPicker.mount({input, value, kind: 'contact', minLength: 0, initial,
            search: async (query, signal) => {
                if (kind === 'contact' && !Number(customer.value)) return [];
                const params = new URLSearchParams({tenant: form.dataset.tenant, kind, customer_id: customer.value || '0', q: query});
                const response = await fetch('/system/tenant-leads/people-search?' + params, {signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Personen konnten nicht geladen werden.');
                return (await response.json()).items || [];
            }
        });
        pickers[kind] = {picker, input, value};
        if (kind === 'contact') customer.addEventListener('change', () => {
            value.value = ''; input.value = ''; picker.refresh();
        });
    });
    // 16.11.2026: Weitere Ansprechpartner; das Feld „Ansprechpartner“ bleibt Hauptansprechpartner.
    const moreRoot = form.querySelector('[data-tenant-lead-more-contacts]');
    const primary = pickers.contact;
    if (moreRoot && primary) {
        const input = moreRoot.querySelector('input[type="search"], input:not([type="hidden"])');
        const value = moreRoot.querySelector('[data-tenant-lead-more-value]');
        const list = moreRoot.querySelector('[data-tenant-lead-more-list]');
        let items = JSON.parse(moreRoot.dataset.initial || '[]');
        input.removeAttribute('name');
        const node = (tag, className, text) => { const el = document.createElement(tag); if (className) el.className = className; if (text != null) el.textContent = text; return el; };
        const initials = name => { const words = String(name || '').trim().split(/\s+/); return ((words[0] || 'A')[0] + (words.length > 1 ? words.at(-1)[0] : '')).toUpperCase(); };
        const iconButton = (icon, label, title, onClick) => {
            const button = node('button', 'wc-button wc-button--ghost wc-button--icon'); button.type = 'button';
            button.setAttribute('aria-label', label); button.title = title;
            const span = node('span'); span.setAttribute('aria-hidden', 'true'); span.setAttribute('uk-icon', icon); button.append(span);
            button.addEventListener('click', onClick); return button;
        };
        const currentPrimary = () => Number(primary.value.value) ? {id: Number(primary.value.value), name: primary.input.value,
            subline: primary.picker.selected.querySelector('.wc-company-picker__copy > span')?.textContent || ''} : null;
        let primaryItem = currentPrimary();
        primary.value.addEventListener('change', () => {
            primaryItem = currentPrimary();
            items = items.filter(item => !primaryItem || item.id !== primaryItem.id);
            render();
        });
        function render() {
            list.replaceChildren();
            moreRoot.querySelectorAll('input[name="additional_contact_ids[]"]').forEach(el => el.remove());
            items.forEach(item => {
                const hidden = node('input'); hidden.type = 'hidden'; hidden.name = 'additional_contact_ids[]'; hidden.value = String(item.id); moreRoot.append(hidden);
                const card = node('div', 'wc-company-picker__selected');
                const copy = node('span', 'wc-company-picker__copy'); copy.append(node('strong', '', item.name), node('span', '', item.subline || 'Ansprechpartner ausgewählt'));
                card.append(node('span', 'wc-company-picker__mark', initials(item.name)), copy,
                    iconButton('star', item.name + ' als Hauptansprechpartner festlegen', 'Als Hauptansprechpartner festlegen', () => {
                        const previous = primaryItem;
                        items = items.filter(entry => entry.id !== item.id);
                        if (previous) items.unshift(previous);
                        primary.picker.choose(item);
                        render();
                    }),
                    iconButton('close', item.name + ' entfernen', 'Ansprechpartner entfernen', () => { items = items.filter(entry => entry.id !== item.id); render(); input.focus(); }));
                list.append(card);
            });
        }
        WenzelCompanyPicker.mount({input, value, kind: 'contact', minLength: 0, label: 'Weitere Ansprechpartner', requireSelection: false,
            search: async (query, signal) => {
                if (!Number(customer.value)) return [];
                const params = new URLSearchParams({tenant: form.dataset.tenant, kind: 'contact', customer_id: customer.value || '0', q: query});
                const response = await fetch('/system/tenant-leads/people-search?' + params, {signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Personen konnten nicht geladen werden.');
                const taken = [primaryItem?.id, ...items.map(item => item.id)].filter(Boolean).map(Number);
                return ((await response.json()).items || []).filter(item => !taken.includes(Number(item.id)));
            },
            onSelect: item => {
                const entry = {id: Number(item.id), name: String(item.name || ''), subline: String(item.subline || '')};
                setTimeout(() => {
                    if (!primaryItem) { primary.picker.choose(entry); }
                    else if (entry.id !== primaryItem.id && !items.some(existing => existing.id === entry.id)) items.push(entry);
                    input.value = ''; value.value = ''; input.companyPicker.refresh(); render();
                    const hint = moreRoot.querySelector('.wc-company-picker__hint'); if (hint) hint.textContent = 'Tippen genügt. Die Trefferliste reagiert sofort.';
                }, 0);
            }
        });
        customer.addEventListener('change', () => { items = []; render(); });
        input.addEventListener('input', () => input.setCustomValidity(''));
        form.addEventListener('submit', event => {
            input.setCustomValidity(input.value.trim() ? 'Bitte den Ansprechpartner aus der Trefferliste auswählen oder das Suchfeld leeren.' : '');
            if (!input.checkValidity()) { event.preventDefault(); input.reportValidity(); }
        });
        render();
    }
})();
