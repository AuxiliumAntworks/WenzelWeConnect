(function () {
    'use strict';
    const form = document.querySelector('[data-tenant-tender-form]');
    if (!form) return;
    const customer = document.getElementById('tenant-tender-customer');
    const companyRoot = form.querySelector('[data-tenant-tender-picker]');
    if (companyRoot) {
        const input = document.getElementById('tenant-tender-customer-search');
        input.removeAttribute('name');
        WenzelCompanyPicker.mount({input, value: customer, label: 'Unternehmen *', initial: JSON.parse(companyRoot.dataset.initial),
            search: async (query, signal) => {
                const params = new URLSearchParams({tenant: form.dataset.tenant, q: query});
                const response = await fetch('/system/tenders/customer-search?' + params, {signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Unternehmen konnten nicht geladen werden.');
                return (await response.json()).items || [];
            }
        });
        form.addEventListener('submit', event => {
            input.setCustomValidity(customer.value && customer.value !== '0' ? '' : 'Bitte ein Unternehmen aus der Trefferliste wählen.');
            if (!input.checkValidity()) { event.preventDefault(); input.reportValidity(); }
        });
    }
    form.addEventListener('submit', () => { const contact = form.querySelector('[name=customer_contact_id]'); if (!contact.value) contact.value = '0'; });
    form.querySelectorAll('[data-tenant-tender-person]').forEach(root => {
        const input = root.querySelector('input:not([type="hidden"])');
        const value = root.querySelector('input[type="hidden"]');
        const kind = root.dataset.tenantTenderPerson;
        const initial = JSON.parse(root.dataset.initial);
        input.removeAttribute('name');
        input.value = initial?.name || '';
        input.required = kind === 'responsible';
        const picker = WenzelCompanyPicker.mount({input, value, kind: 'contact', minLength: 0, initial,
            search: async (query, signal) => {
                if (kind === 'contact' && !Number(customer.value)) return [];
                const params = new URLSearchParams({tenant: form.dataset.tenant, kind, customer_id: customer.value || '0', q: query});
                const response = await fetch('/system/tenders/contact-search?' + params, {signal, headers: {Accept: 'application/json'}});
                if (!response.ok) throw new Error('Personen konnten nicht geladen werden.');
                return (await response.json()).items || [];
            }
        });
        if (kind === 'contact') customer.addEventListener('change', () => {
            value.value = '0'; input.value = ''; picker.refresh();
        });
    });
})();
