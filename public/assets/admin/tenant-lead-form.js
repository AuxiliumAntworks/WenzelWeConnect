(function () {
    'use strict';
    const root = document.querySelector('[data-tenant-lead-picker]');
    if (!root) return;
    const input = document.getElementById('tenant-lead-customer-search');
    const value = document.getElementById('tenant-lead-customer');
    // The visible search is not part of the signed write payload.
    input.removeAttribute('name');
    WenzelCompanyPicker.mount({input, value, label: 'Unternehmen *', initial: JSON.parse(root.dataset.initial),
        search: async (query, signal) => {
            const params = new URLSearchParams({tenant: root.dataset.tenant, q: query});
            const response = await fetch('/system/tenant-leads/customer-search?' + params, {signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('Unternehmen konnten nicht geladen werden.');
            return (await response.json()).items || [];
        }
    });
    root.closest('form').addEventListener('submit', event => {
        input.setCustomValidity(value.value && value.value !== '0' ? '' : 'Bitte ein Unternehmen aus der Trefferliste wählen.');
        if (!input.checkValidity()) { event.preventDefault(); input.reportValidity(); }
    });
})();
